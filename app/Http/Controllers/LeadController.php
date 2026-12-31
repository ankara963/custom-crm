<?php

namespace App\Http\Controllers;

use App\Http\Requests\LeadRequest;
use App\Models\Broker;
use App\Models\Lead;
use App\Models\Service;
use App\Models\Task;
use App\Models\User;
use App\Support\ActionReceipt;
use App\Support\ActivityWriter;
use App\Support\BusinessClock;
use App\Support\ContactKeys;
use App\Support\History;
use App\Support\LeadIntake;
use App\Support\LeadMatches;
use App\Support\LocalTime;
use App\Support\NextAction;
use App\Support\Outreach;
use App\Support\RecordReturn;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LeadController extends Controller
{
    public function __construct(private BusinessClock $clock, private LeadMatches $matches) {}

    public function matches(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['nullable', 'string', 'max:254'],
            'phone' => ['nullable', 'string', 'max:40'],
            'exclude_id' => ['nullable', 'integer', 'min:1'],
        ]);

        return response()->json($this->matches->suggestions(
            $data['email'] ?? null, $data['phone'] ?? null, $data['exclude_id'] ?? null,
        ))->header('Cache-Control', 'private, no-store');
    }

    public function store(LeadRequest $request): RedirectResponse
    {
        $fields = $request->safe()->except(['request_key', 'save_and_new', 'intake', ...LeadIntake::DOCUMENTS]);
        $intake = null;
        if ($request->has('intake')) {
            $intake = new LeadIntake($request->validated('intake'), array_filter($request->safe()->only(LeadIntake::DOCUMENTS)));
            $fields['intake'] = $intake->fingerprint();
        }
        ksort($fields);
        $hash = hash('sha256', json_encode($fields, JSON_THROW_ON_ERROR));
        $key = strtolower($request->validated('request_key'));
        $actor = $request->user();

        $generation = $request->input('generation');
        $lead = $this->persist(function () use ($actor, $fields, $hash, $key, $intake, $generation): Lead {
            $existing = Lead::query()->where('creator_id', $actor->id)->where('request_key', $key)->first();
            if ($existing) {
                if ($existing->request_hash !== $hash) {
                    throw ValidationException::withMessages(['request_key' => 'This form was already saved with different details. Start a new lead.']);
                }

                return $existing;
            }

            $brokerId = $fields['broker_id'] ?? null;
            if ($brokerId && ! Broker::query()->where('active', true)->whereKey($brokerId)->exists()) {
                throw ValidationException::withMessages(['broker_id' => 'Choose an active broker.']);
            }
            $this->validateService($fields['service_id'] ?? null);
            $owner = $this->activeOwner($fields['owner_id']);
            $contact = $this->matches->resolve(
                $fields['email'] ?? null, $fields['phone'] ?? null, $fields['contact_id'] ?? null, $fields['separate'] ?? false,
            );

            $lead = Lead::query()->create([
                ...$this->editable($fields),
                'key' => 'demo-'.Str::lower((string) Str::ulid()),
                'walkthrough_key' => $contact?->walkthrough_key,
                'contact_id' => $contact?->id,
                'source' => $fields['source'],
                'broker_id' => $brokerId,
                'creator_id' => $actor->id,
                'owner_id' => $owner->id,
                'entered_at' => $this->clock->now()->utc(),
                'stage' => 'New lead',
                'request_key' => $key,
                'request_hash' => $hash,
                'private_intake' => $intake?->store($generation),
            ]);

            $call = ($fields['next_action_type'] ?? 'task') === 'call';
            if (! $call && $lead->next_action) {
                NextAction::write($lead, $lead->next_action, $lead->next_action_date?->toDateString(), true);
            }
            $initial = [
                'Stage' => $lead->stage,
                'Owner' => $owner->name,
                'Referred by' => $lead->broker?->name ?? ucfirst($lead->source),
                'Linked contact' => $contact?->name,
                ...$this->snapshot($lead),
            ];
            $this->record($lead, $actor, 'created', $this->changes([], $initial));
            if ($call) {
                (new ActivityWriter($lead, $actor, $key, $this->clock->now()))->execute('schedule', [
                    'kind' => 'call', 'subject' => $fields['next_action'], 'assignee_id' => $fields['assignee_id'],
                    'due_at' => $fields['due_at'], 'due_offset' => $fields['due_offset'] ?? null,
                ], null);
            }

            return $lead;
        });

        if ($request->boolean('from_mail') && $actor->can('admin')) {
            return to_route('outlook.index')->with('success', 'Lead saved. Choose Link existing to attach the email.');
        }

        return $this->saved($request, $lead, 'Lead saved.', $request->boolean('save_and_new'));
    }

    public function update(LeadRequest $request, Lead $lead): RedirectResponse
    {
        $fields = $request->validated();

        $this->modify($request, $lead, function () use ($lead, $request, $fields): void {
            $this->checkVersion($lead, $request);
            $data = $this->editable($fields) + $lead->only(['email', 'phone', 'service_id']);
            if ((int) $data['service_id'] !== (int) $lead->service_id) {
                $this->validateService($data['service_id']);
            }

            $email = $data['email'] ?? null;
            $phone = $data['phone'] ?? null;
            if (ContactKeys::email($email) !== $lead->normalized_email || ContactKeys::phone($phone) !== $lead->normalized_phone) {
                $this->matches->resolve($email, $phone, null, $fields['separate'] ?? false, $lead);
            }

            if ($lead->parked_at) {
                unset($data['next_action'], $data['next_action_date']);
            } elseif (array_key_exists('next_action', $data) && $data['next_action'] === null) {
                $data['next_action_date'] = null;
            }
            $before = $this->snapshot($lead);
            if ($lead->converted_at && isset($data['service_id']) && (int) $data['service_id'] !== (int) $lead->service_id) {
                throw ValidationException::withMessages(['service_id' => 'The service is fixed after conversion.']);
            }
            if ($lead->converted_at) {
                unset($data['service_id']);
            }
            $subject = array_key_exists('next_action', $data) ? $data['next_action'] : $lead->next_action;
            $date = array_key_exists('next_action_date', $data) ? $data['next_action_date'] : $lead->next_action_date?->toDateString();
            unset($data['next_action'], $data['next_action_date']);
            $editedTask = null;
            if ($subject !== $lead->next_action || $date !== $lead->next_action_date?->toDateString()) {
                $previousDue = $lead->nextTask()->first()?->due_at?->setTimezone(config('leviosa.timezone'))->format('Y-m-d H:i T');
                $editedTask = NextAction::write($lead, $subject, $date);
            }
            $lead->fill($data);
            $changes = $this->changes($before, $this->snapshot($lead));
            // Editing the first task can put a different task first, even one with identical text.
            if ($editedTask) {
                $changes['Task #'.$editedTask->id] = [
                    'old' => $before['Next action'] ? trim($before['Next action'].' '.$previousDue) : null,
                    'new' => $editedTask->state === 'canceled' ? 'Canceled' : $editedTask->subject.' '.$editedTask->due_at->setTimezone(config('leviosa.timezone'))->format('Y-m-d H:i T'),
                ];
            }
            if ($changes) {
                $this->commitEdit($lead, $request->user(), 'updated', $changes);
            }
        });

        return $this->saved($request, $lead, 'Changes saved.');
    }

    public function reassign(Request $request, Lead $lead): RedirectResponse
    {
        $data = $request->validate(['owner_id' => ['required', 'integer', 'min:1']]);
        $this->modify($request, $lead, function () use ($request, $lead, $data): void {
            $this->checkVersion($lead, $request);
            $owner = $this->activeOwner($data['owner_id']);
            if ($lead->owner_id === $owner->id) {
                return;
            }
            $changes = ['Owner' => [
                'old' => $lead->owner->name, 'new' => $owner->name,
                'old_id' => $lead->owner_id, 'new_id' => $owner->id,
            ]];
            $lead->owner_id = $owner->id;
            $this->commitEdit($lead, $request->user(), 'reassigned', $changes);
        });

        return $this->saved($request, $lead, 'Owner updated.');
    }

    public function park(Request $request, Lead $lead): RedirectResponse
    {
        $data = $request->validate([
            'park_reason' => ['required', 'string', 'max:500'],
            'confirmed' => ['accepted'],
        ]);
        $this->modify($request, $lead, function () use ($lead, $request, $data): void {
            $this->checkVersion($lead, $request);
            if ($lead->parked_at || $lead->converted_at) {
                throw ValidationException::withMessages(['park_reason' => 'Only open leads can be parked.']);
            }

            $lead->tasks()->where('state', 'open')->update(['state' => 'paused', 'revision' => DB::raw('revision + 1')]);
            $lead->parked_at = $this->clock->now()->utc();
            $lead->park_reason = $data['park_reason'];
            $this->commitEdit($lead, $request->user(), 'parked', $this->changes([], [
                'Reason' => $lead->park_reason,
                'Paused action' => $lead->next_action,
                'Original date' => $lead->next_action_date?->toDateString(),
            ]));
        });

        return $this->saved($request, $lead, 'Lead parked.');
    }

    public function restore(Request $request, Lead $lead): RedirectResponse
    {
        $data = $request->validate([
            'next_action' => ['required', 'string', 'max:200'],
            'next_action_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$this->clock->now()->toDateString()],
            'resume' => ['sometimes', 'array', 'list'],
            'resume.*.id' => ['required', 'integer', 'distinct'],
            'resume.*.due_at' => ['required', 'string'],
            'resume.*.offset' => ['nullable', 'string'],
        ]);
        $this->modify($request, $lead, function () use ($lead, $request, $data): void {
            $this->checkVersion($lead, $request);
            if (! $lead->parked_at) {
                throw ValidationException::withMessages(['next_action' => 'This lead is already open.']);
            }

            $changes = [
                'Next action' => ['old' => $lead->next_action, 'new' => $data['next_action']],
                'Action date' => ['old' => $lead->next_action_date?->toDateString(), 'new' => $data['next_action_date'] ?? null],
            ];
            $lead->parked_at = null;
            $lead->park_reason = null;
            $paused = $lead->tasks()->where('state', 'paused')->with('assignee:id,name,active,demo_account')->lockForUpdate()->get()->keyBy('id');
            if (! empty($data['resume'])) {
                Outreach::requirePhone($lead);
            }
            foreach ($data['resume'] ?? [] as $i => $choice) {
                $task = $paused->pull($choice['id']);
                if (! $task || $task->kind !== 'call' || ! $task->assignee->active || ! $task->assignee->demo_account) {
                    throw ValidationException::withMessages(['resume' => 'Select a paused call with an active assignee from this inquiry.']);
                }
                $due = LocalTime::parse($choice['due_at'], $choice['offset'] ?? null, "resume.$i.due_at");
                if ($due->lte($this->clock->now())) {
                    throw ValidationException::withMessages(['resume' => 'Choose a future time for each resumed call.']);
                }
                $before = $this->taskSummary($task);
                $task->update(['state' => 'open', 'due_at' => $due, 'revision' => $task->revision + 1]);
                $changes['Resumed call #'.$task->id] = ['old' => $before, 'new' => $this->taskSummary($task)];
            }
            foreach ($paused as $task) {
                $task->update(['state' => 'canceled', 'canceled_at' => $this->clock->now()->utc(), 'revision' => $task->revision + 1, 'disposition' => 'Superseded when lead restored']);
                $changes['Canceled '.$task->kind.' #'.$task->id] = $this->taskSummary($task);
            }
            $newTask = NextAction::write($lead, $data['next_action'], $data['next_action_date'] ?? null, true);
            $changes['New task'] = $this->taskSummary($newTask);
            $changes['Next action']['new'] = $lead->next_action;
            $changes['Action date']['new'] = $lead->next_action_date?->toDateString();
            $this->commitEdit($lead, $request->user(), 'restored', $changes);
        });

        return $this->saved($request, $lead, 'Lead restored.');
    }

    private function taskSummary(Task $task): string
    {
        return $task->subject.' · '.$task->assignee->name.' · '.$task->due_at->setTimezone(config('leviosa.timezone'))->format('M j, Y H:i T');
    }

    private function modify(Request $request, Lead $lead, Closure $work): void
    {
        // Phase 1 clients can still submit an edit guarded by its version alone.
        if (! $request->filled('request_key')) {
            $this->persist($work);

            return;
        }
        ActionReceipt::run($request, $request->route()->getName().':'.$lead->id, function () use ($work, $lead): array {
            $work();

            return ['lead_id' => $lead->id, 'version' => $lead->version];
        });
    }

    private function checkVersion(Lead $lead, Request $request): void
    {
        $data = $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $lead->lockForUpdate()->findOrFail($lead->id);
        $lead->refresh();
        if (in_array($request->route()->getName(), ['leads.update', 'leads.owner'], true) && in_array($lead->stage, ['Closed', 'Completed'], true)) {
            throw ValidationException::withMessages(['version' => 'Finished jobs are read-only. You can still log activities.']);
        }
        if ($lead->converted_at && $request->has('stage')) {
            throw ValidationException::withMessages(['version' => 'Use the deal actions to change stage.']);
        }
        if ($lead->version !== (int) $data['version']) {
            throw ValidationException::withMessages(['version' => 'Someone changed this lead. Reload it before making changes.']);
        }
    }

    private function activeOwner(int $id): User
    {
        $owner = User::query()->whereNotNull('demo_account')->where('active', true)->find($id);
        if (! $owner) {
            throw ValidationException::withMessages(['owner_id' => 'Choose an active team member.']);
        }

        return $owner;
    }

    private function validateService(?int $id): void
    {
        if ($id && ! Service::query()->where('active', true)->whereKey($id)->exists()) {
            throw ValidationException::withMessages(['service_id' => 'Choose an active service.']);
        }
    }

    private function editable(array $data): array
    {
        return array_intersect_key($data, array_flip([
            'name', 'email', 'phone', 'service_id', 'note', 'next_action', 'next_action_date',
        ]));
    }

    private function snapshot(Lead $lead): array
    {
        return [
            'Name' => $lead->name, 'Email' => $lead->email, 'Phone' => $lead->phone,
            'Service' => $lead->load('service:id,name')->service?->name,
            'Note' => $lead->note, 'Next action' => $lead->next_action,
            'Action date' => $lead->next_action_date?->toDateString(),
        ];
    }

    private function changes(array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $field => $new) {
            $old = $before[$field] ?? null;
            if ($old !== $new) {
                $changes[$field] = compact('old', 'new');
            }
        }

        return $changes;
    }

    private function commitEdit(Lead $lead, User $actor, string $type, array $changes): void
    {
        $lead->version++;
        $lead->save();
        $this->record($lead, $actor, $type, $changes);
    }

    private function record(Lead $lead, User $actor, string $type, array $changes): void
    {
        History::record($lead, $actor, $type, $changes, $lead, (string) Str::uuid(), $this->clock->now());
    }

    private function persist(Closure $work): mixed
    {
        try {
            return DB::transaction($work);
        } catch (QueryException $error) {
            report($error);
            throw ValidationException::withMessages(['save' => 'Could not save this lead. Your changes are still here. Please retry.']);
        }
    }

    private function saved(Request $request, Lead $lead, string $message, bool $again = false): RedirectResponse
    {
        $return = RecordReturn::from($request);

        if ($again) {
            return redirect($return ?? route('leads.index'))->with('success', $message);
        }

        if ($request->integer('record_deal_id') && $lead->deal()->whereKey($request->integer('record_deal_id'))->exists()) {
            return to_route('deals.show', ['deal' => $request->integer('record_deal_id'), 'return_to' => $return])->with('success', $message);
        }

        return to_route('leads.show', ['lead' => $lead, 'return_to' => $return])->with('success', $message);
    }
}
