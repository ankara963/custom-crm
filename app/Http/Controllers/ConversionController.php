<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Service;
use App\Models\User;
use App\Support\ActionReceipt;
use App\Support\BusinessClock;
use App\Support\History;
use App\Support\SalesOutreach;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ConversionController extends Controller
{
    public function preview(Lead $lead): JsonResponse
    {
        if ($lead->converted_at || $lead->parked_at) {
            throw ValidationException::withMessages(['version' => 'This lead is no longer open. Reload for its current status.']);
        }

        $lead->load(['owner:id,name,active', 'creator:id,name', 'broker:id,name', 'service:id,name,active'])
            ->loadCount(['interactions', 'tasks as open_tasks_count' => fn (Builder $q) => $q->where('state', 'open')]);
        $contacts = $this->candidates($lead);

        return response()->json([
            'lead' => $lead->only('id', 'name', 'version', 'email', 'phone', 'source', 'broker', 'service', 'creator',
                'owner', 'contact_id', 'next_action', 'open_tasks_count', 'interactions_count'),
            'contacts' => $contacts->map(fn (Contact $contact) => $contact->only('id', 'name', 'email', 'phone', 'company', 'do_not_contact_at')),
            'tasks' => $lead->tasks()->where('state', 'open')->with('assignee:id,name')
                ->orderBy('due_at')->orderBy('id')->get(['id', 'subject', 'assignee_id', 'due_at']),
            'recent' => $lead->interactions()->latest('occurred_at')->latest('id')->limit(3)
                ->get(['id', 'kind', 'subject', 'outcome', 'occurred_at']),
            'review' => $this->review($contacts),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, Lead $lead, BusinessClock $clock): RedirectResponse
    {
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:200'],
            'service_id' => ['required', 'integer', 'min:1'],
            'choice' => ['required', Rule::in(['reuse', 'new'])],
            'contact_id' => ['required_if:choice,reuse', 'prohibited_if:choice,new', 'nullable', 'integer', 'min:1'],
            'company' => ['prohibited_if:choice,reuse', 'nullable', 'string', 'max:150'],
            'review' => ['required', 'string', 'size:64'],
            'stage' => ['prohibited'],
        ]);

        $result = ActionReceipt::run($request, "convert:{$lead->id}", function () use ($request, $lead, $clock, $data): array {
            $lead = Lead::lockForUpdate()->findOrFail($lead->id);
            if ($existing = $lead->deal()->first()) {
                return ['deal_id' => $existing->id, 'contact_id' => $existing->contact_id, 'existing' => true];
            }

            if ($lead->converted_at || $lead->parked_at || $lead->stage !== 'New lead' || $lead->version !== (int) $data['version']) {
                throw ValidationException::withMessages(['version' => 'The lead changed. Reload it before converting.']);
            }
            if (! User::whereNotNull('demo_account')->where('active', true)->whereKey($lead->owner_id)->exists()) {
                throw ValidationException::withMessages(['version' => 'Assign the lead to an active owner before converting.']);
            }
            $service = Service::where('active', true)->find($data['service_id']);
            if (! $service) {
                throw ValidationException::withMessages(['service_id' => 'Select an active service.']);
            }

            $contacts = $this->candidates($lead);
            if ($data['review'] !== $this->review($contacts)) {
                throw ValidationException::withMessages(['version' => 'Contact details changed. Reload to review the matches again.']);
            }
            if ($lead->contact_id && $contacts->find($lead->contact_id)?->do_not_contact_at
                && ($data['choice'] !== 'reuse' || (int) $data['contact_id'] !== $lead->contact_id)) {
                throw ValidationException::withMessages(['contact_id' => 'Keep the linked customer to preserve their Do not contact request.']);
            }
            if ($data['choice'] === 'reuse') {
                $contact = $contacts->find($data['contact_id']);
                if (! $contact) {
                    throw ValidationException::withMessages(['contact_id' => 'Choose a matching contact or create a new one.']);
                }
            } else {
                $contact = Contact::create([
                    ...$lead->only('name', 'email', 'phone', 'owner_id'),
                    'company' => $data['company'] ?? null, 'key' => 'demo-contact-'.Str::lower((string) Str::ulid()),
                ]);
            }

            $at = $clock->now()->utc();
            $deal = Deal::create([
                'lead_id' => $lead->id, 'contact_id' => $contact->id, 'service_id' => $service->id,
                'converted_by' => $request->user()->id, 'converted_at' => $at, 'name' => $data['name'],
            ]);
            $before = $lead->contact_id;
            $lead->forceFill([
                'contact_id' => $contact->id, 'walkthrough_key' => $contact->walkthrough_key,
                'converted_at' => $at, 'version' => $lead->version + 1,
            ])->save();
            if ($contact->do_not_contact_at) {
                SalesOutreach::cancel($lead, 'Do not contact');
            }
            History::record($lead, $request->user(), 'converted', [
                'Deal' => $deal->name, 'Service' => $service->name,
                'Contact' => $contact->name, 'Contact ID' => ['old' => $before, 'new' => $contact->id],
            ], $deal, $request->input('request_key'), $at);

            return ['deal_id' => $deal->id, 'contact_id' => $contact->id, 'existing' => false];
        });

        return to_route('deals.show', $result['deal_id'])->with('success', $result['existing']
            ? 'This lead was already converted. Here is the existing deal.'
            : 'Deal created. Activities and attribution are preserved.');
    }

    /** @return Collection<int, Contact> */
    private function candidates(Lead $lead): Collection
    {
        return Contact::where(function (Builder $match) use ($lead): void {
            $match->whereRaw('lower(name) = ?', [Str::lower($lead->name)]);
            if ($lead->contact_id) {
                $match->orWhereKey($lead->contact_id);
            }
            if ($lead->normalized_email) {
                $match->orWhere('normalized_email', $lead->normalized_email);
            }
            if ($lead->normalized_phone) {
                $match->orWhere('normalized_phone', $lead->normalized_phone);
            }
        })->orderBy('id')->get(['id', 'name', 'email', 'phone', 'company', 'version', 'walkthrough_key', 'do_not_contact_at']);
    }

    /** @param  Collection<int, Contact>  $contacts */
    private function review(Collection $contacts): string
    {
        return hash('sha256', $contacts->toJson());
    }
}
