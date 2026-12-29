<?php

namespace App\Support;

use App\Contracts\CallProvider;
use App\Http\Requests\LiveCallRequest;
use App\Models\DemoCall;
use App\Models\DemoState;
use App\Models\Lead;
use App\Models\LiveCall;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

final class LiveCalls
{
    private const PROVIDER_ID = ['required', 'string', 'regex:/^[a-zA-Z0-9.:_-]{1,150}$/D'];

    public function available(): bool
    {
        $adapter = config('calling.adapter');
        $account = config('calling.account');

        return is_string($adapter) && is_subclass_of($adapter, CallProvider::class)
            && (app()->environment('testing') || ! str_starts_with(strtolower(ltrim($adapter, '\\')), 'tests\\'))
            && is_string($account) && filled($account) && strlen($account) <= 100
            && is_string(config('calling.webhook_secret')) && filled(config('calling.webhook_secret'));
    }

    public function start(LiveCallRequest $request, Lead $lead): LiveCall
    {
        abort_unless($this->available(), 503, 'Live dialing is unavailable. No call was placed.');
        $send = false;
        $call = $this->reserve($request, 'dial:'.$lead->id, function () use ($request, $lead, &$send): LiveCall {
            $lead = Lead::lockForUpdate()->findOrFail($lead->id);
            $actor = $request->user();
            $data = $request->validated();
            if ($lead->parked_at) {
                throw ValidationException::withMessages(['lead' => 'Restore the inquiry before calling.']);
            }
            Outreach::requirePhone($lead, $data['outreach_version']);
            $outreach = Outreach::for($lead);
            $task = null;
            if (isset($data['task_id'])) {
                $task = $lead->tasks()->lockForUpdate()->findOrFail($data['task_id']);
                if ($task->state !== 'open' || $task->kind !== 'call' || $task->revision !== (int) $data['revision']) {
                    throw ValidationException::withMessages(['revision' => 'This callback has changed. Refresh the queue.']);
                }
            }
            abort_unless($actor->can('admin') || ($task?->assignee_id ?? $lead->owner_id) === $actor->id, 403);
            if (($data['cold'] ?? false) && ! ActivityQueue::coldCalls()->whereKey($lead->id)->exists()) {
                throw ValidationException::withMessages(['cold' => 'This inquiry is no longer in Cold calls.']);
            }
            if (! $task && ! ($data['cold'] ?? false)) {
                $callbacks = $lead->tasks()->where('state', 'open')->where('kind', 'call')->limit(2)->pluck('assignee_id');
                if ($callbacks->count() > 1) {
                    throw ValidationException::withMessages(['task_id' => 'Choose the scheduled callback before dialing.']);
                }
                abort_if($callbacks->isNotEmpty() && $callbacks->first() !== $actor->id && ! $actor->can('admin'), 403);
            }
            $preview = DemoCall::whereIn('state', DemoCall::ACTIVE)->where('expires_at', '>', now())
                ->where(function (Builder $calls) use ($lead): void {
                    $calls->where('lead_id', $lead->id);
                    if ($lead->contact_id) {
                        $calls->orWhereIn('lead_id', Lead::select('id')->where('contact_id', $lead->contact_id));
                    }
                });
            if ($preview->exists()) {
                throw ValidationException::withMessages(['call' => 'Close the existing call simulation before dialing.']);
            }
            if (LiveCall::activeFor($lead, $actor->id)->exists()) {
                throw ValidationException::withMessages(['call' => 'A call is already in progress or awaiting provider confirmation.']);
            }
            $send = true;

            return LiveCall::create([
                'generation' => $data['generation'], 'lead_id' => $lead->id, 'contact_id' => $lead->contact_id,
                'deal_id' => $lead->deal?->contact_id === $lead->contact_id ? $lead->deal?->id : null,
                'task_id' => $task?->id, 'task_revision' => $task?->revision,
                'actor_id' => $actor->id, 'caller' => $actor->name, 'recipient' => $outreach['name'] ?: $lead->name,
                'phone' => $outreach['phone'], 'call_key' => (string) Str::uuid(), 'account' => config('calling.account'),
                'state' => 'starting', 'started_at' => now()->utc(),
            ]);
        });

        return $send ? $this->dispatch($call, true) : $call;
    }

    public function end(LiveCallRequest $request, int $id): LiveCall
    {
        $send = false;
        $call = $this->reserve($request, 'hang-up:'.$id, function () use ($request, $id, &$send): LiveCall {
            $call = $this->owned($request, $id);
            if ($call->ended_at || $call->end_requested_at) {
                return $call;
            }
            abort_unless($this->available() && $call->account === config('calling.account'), 503, 'The calling provider is unavailable.');
            if (! $call->provider_id) {
                throw ValidationException::withMessages(['call' => 'Awaiting provider confirmation.']);
            }
            $call->update(['end_requested_at' => now()->utc()]);
            $send = true;

            return $call;
        });

        return $send ? $this->dispatch($call, false) : $call;
    }

    public function canSchedule(LiveCall $call): bool
    {
        if (! $call->ended_at || $call->followed_up_at) {
            return false;
        }
        $lead = Lead::find($call->lead_id);

        return $lead && ! $lead->parked_at && ! SalesOutreach::blocked($lead)
            && $this->sameDestination($call, $lead);
    }

    private function sameDestination(LiveCall $call, Lead $lead): bool
    {
        $phone = Outreach::for($lead)['phone'];

        return $phone && (! $call->contact_id || $lead->contact_id === $call->contact_id)
            && ContactKeys::phone($phone) === ContactKeys::phone($call->phone);
    }

    public function followUp(LiveCallRequest $request, int $id): LiveCall
    {
        return $this->reserve($request, 'dial-follow-up:'.$id, function () use ($request, $id): LiveCall {
            $call = $this->owned($request, $id);
            if (! $call->ended_at || $call->followed_up_at) {
                throw ValidationException::withMessages(['call' => 'This call is still active or its follow-up was already saved.']);
            }
            $data = $request->validated();
            if ($data['callback'] ?? false) {
                $lead = Lead::lockForUpdate()->findOrFail($call->lead_id);
                Outreach::requirePhone($lead);
                if (! $this->sameDestination($call, $lead)) {
                    throw ValidationException::withMessages(['phone' => 'The destination changed. Review the current contact before scheduling.']);
                }
                $writer = new ActivityWriter($lead, $request->user(), $data['request_key'], app(BusinessClock::class)->now());
                $task = $writer->execute('schedule', ['kind' => 'call', 'subject' => 'Call '.$call->recipient] + $data, null);
                $call->callback_task_id = $task['task_id'];
            }
            $call->notes = $data['notes'] ?? null;
            $call->followed_up_at = now()->utc();
            $call->save();

            return $call;
        });
    }

    private function owned(Request $request, int $id): LiveCall
    {
        return LiveCall::current()->where('actor_id', $request->user()->id)->lockForUpdate()->findOrFail($id);
    }

    /** Commit the receipt before calling the provider. A lost response can only read this attempt. */
    private function reserve(LiveCallRequest $request, string $operation, Closure $work): LiveCall
    {
        return DB::transaction(function () use ($request, $operation, $work): LiveCall {
            $generation = DemoState::where('target', DemoDataset::TARGET)->lockForUpdate()->value('generation');
            if (! $generation || $generation !== $request->input('generation')) {
                throw ValidationException::withMessages(['generation' => 'Reload this workspace before continuing.']);
            }
            $result = ActionReceipt::run($request, $operation, fn () => ['id' => $work()->id]);

            return $this->owned($request, $result['id']);
        });
    }

    private function dispatch(LiveCall $call, bool $start): LiveCall
    {
        try {
            $adapter = app(config('calling.adapter'));
            $result = $start
                ? $adapter->start($call->account, $call->call_key, $call->actor_id, $call->phone)
                : $adapter->end($call->account, $call->call_key, $call->provider_id);
            $this->apply($call, $result, CarbonImmutable::now('UTC'));
        } catch (Throwable) {
            // Neither a timeout nor an invalid provider response proves the call failed.
            $pending = LiveCall::whereKey($call->id)->whereNull('ended_at');
            if ($start) {
                $pending->where('state', 'starting');
            } else {
                // A signed update may already have resolved this hang-up while the adapter waited.
                $pending->where('end_requested_at', $call->end_requested_at);
            }
            $pending->update(['state' => 'unknown']);
        }

        return $call->refresh();
    }

    public function webhook(Request $request): void
    {
        $request->headers->set('Accept', 'application/json');
        abort_unless($this->available(), 503);
        $timestamp = (string) $request->header('X-Call-Timestamp');
        $signature = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), config('calling.webhook_secret'));
        abort_unless(ctype_digit($timestamp) && abs(now()->timestamp - (int) $timestamp) <= 300
            && hash_equals($signature, (string) $request->header('X-Call-Signature')), 401);
        abort_unless($request->isJson(), 415);
        $data = Validator::make($request->json()->all(), [
            'account' => ['required', 'string', 'max:100'],
            'call_key' => ['required', 'uuid'],
            'occurred_at' => ['required', 'date', 'regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D'],
        ])->validate();
        abort_unless($data['account'] === config('calling.account'), 403);
        $call = LiveCall::where('account', $data['account'])->where('call_key', $data['call_key'])->firstOrFail();
        $at = CarbonImmutable::parse($data['occurred_at'])->utc();
        abort_if($at->gt(now()->addMinutes(5)) || $at->lt($call->started_at->subMinutes(5)), 422);
        $this->apply($call, $request->json()->all(), $at, webhook: true);
    }

    private function apply(LiveCall $attempt, array $event, CarbonImmutable $at, bool $webhook = false): void
    {
        $data = Validator::make($event, [
            'provider_id' => self::PROVIDER_ID,
            'state' => ['required', 'string', Rule::in(['ringing', 'connected', ...LiveCall::FINAL_STATES])],
        ])->validate();

        DB::transaction(function () use ($attempt, $data, $at, $webhook): void {
            $generation = DemoState::where('target', DemoDataset::TARGET)->lockForUpdate()->value('generation');
            $call = LiveCall::whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            if (($call->provider_id !== null && $call->provider_id !== $data['provider_id'])
                || LiveCall::where('account', $call->account)->where('provider_id', $data['provider_id'])->whereKeyNot($call->id)->exists()) {
                abort(409, 'Provider call identifier mismatch.');
            }
            $state = $data['state'];
            if ($call->ended_at) {
                return;
            }
            if ($call->end_requested_at && in_array($state, ['ringing', 'connected'], true)) {
                // A later signed event can permit a new manual hang-up. Never replay the original request.
                if (! $webhook || $at->timestamp <= $call->end_requested_at->timestamp ||
                    ($call->connected_at && $state === 'ringing')) {
                    return;
                }
                $call->end_requested_at = null;
            } elseif ($call->state === $state ||
                ($call->connected_at && ! in_array($state, ['completed', 'failed'], true))) {
                return;
            }
            $call->state = $state;
            $call->provider_id = $data['provider_id'];
            if ($state === 'connected') {
                $call->connected_at ??= $at->max($call->started_at);
            }
            if (in_array($state, LiveCall::FINAL_STATES, true)) {
                $call->ended_at = $at->max($call->connected_at ?? $call->started_at);
                if ($generation === $call->generation && $call->task_id) {
                    $this->consume($call);
                }
            }
            $call->save();
        });
    }

    private function consume(LiveCall $call): void
    {
        $lead = Lead::lockForUpdate()->find($call->lead_id);
        $task = $lead?->tasks()->whereKey($call->task_id)->where('kind', 'call')
            ->where('revision', $call->task_revision)->where('state', 'open')->lockForUpdate()->first();
        if (! $task) {
            return;
        }
        $task->update([
            'state' => 'completed', 'completed_at' => $call->ended_at, 'disposition' => LiveCall::OUTCOMES[$call->state],
            'revision' => $task->revision + 1,
        ]);
        $lead->increment('version');
        NextAction::sync($lead);
    }
}
