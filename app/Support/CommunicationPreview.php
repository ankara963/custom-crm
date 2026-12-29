<?php

namespace App\Support;

use App\Models\DemoCall;
use App\Models\EmailDraft;
use App\Models\Lead;
use App\Models\LiveCall;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/** Preview actions only write local records. The caller already holds the inquiry lock. */
final readonly class CommunicationPreview
{
    public function __construct(private BusinessClock $clock) {}

    public static function qaControls(): bool
    {
        return in_array(config('app.env'), ['local', 'testing'], true);
    }

    public function context(Lead $lead, User $actor): array
    {
        $lead->load('deal:id,lead_id,name,follow_up_status,follow_up_at');
        $session = DemoCall::where('actor_id', $actor->id)->whereIn('state', DemoCall::ACTIVE)
            ->where('expires_at', '>', now())->whereHas('lead')->with('lead:id,name')->first();
        $drafts = EmailDraft::where('lead_id', $lead->id)->where('author_id', $actor->id);
        $draft = (clone $drafts)->whereNull('sent_interaction_id')->first();
        $outgoing = $drafts->whereNotNull('sent_interaction_id')->whereNull('reply_interaction_id')->latest('id')->first();

        $outreach = Outreach::for($lead);

        return [
            'qa_controls' => self::qaControls(),
            'outreach' => $outreach,
            'preview_recipient' => $outreach['blocked'] ? null : $this->recipient($outreach),
            'last_note' => $lead->interactions()->where('kind', 'note')->latest('occurred_at')->latest('id')->value('summary') ?? $lead->note,
            'deal' => $lead->deal?->only('id', 'lead_id', 'name'),
            'session' => $session ? $this->sessionData($session) : null,
            'calls' => $outreach['blocked'] || ! $outreach['phone'] ? [] : $lead->tasks()->where('kind', 'call')->where('state', 'open')->orderBy('due_at')->orderBy('id')
                ->get(['id', 'subject', 'due_at', 'revision', 'assignee_id']),
            'outcomes' => DemoCall::OUTCOMES,
            'draft' => $draft?->only('id', 'revision', 'recipient', 'subject', 'body', 'quote_id'),
            'outgoing' => $outgoing?->only('id', 'revision', 'recipient', 'subject'),
            'quotes' => $lead->deal?->quotes()->where('status', 'given')->latest('version')->get(['id', 'version', 'amount_cents']) ?? [],
        ];
    }

    public function perform(Lead $lead, User $actor, string $operation, array $data): array
    {
        if ($lead->parked_at && $operation !== 'cancel') {
            throw ValidationException::withMessages(['save' => 'Restore the parked inquiry before using communication previews.']);
        }
        $result = match ($operation) {
            'start' => $this->start($lead, $actor, $data),
            'end','finish','cancel' => $this->updateCall($lead, $actor, $operation, $data),
            'draft' => $this->saveDraft($lead, $actor, $data),
            'send','reply' => $this->simulateEmail($lead, $actor, $operation, $data),
        };
        if ($data['simulate_failure'] ?? false) {
            throw ValidationException::withMessages(['save' => 'Simulated save failure. Nothing was saved. Retry with your entries intact.']);
        }

        return $result;
    }

    private function sessionData(DemoCall $call): array
    {
        return $call->only(['id', 'lead_id', 'task_id', 'state', 'started_at', 'ended_at', 'expires_at']) + [
            'name' => $call->lead->name,
            'elapsed' => $call->elapsed(),
            'subject' => $call->task?->subject,
        ];
    }

    private function start(Lead $lead, User $actor, array $data): array
    {
        Outreach::requirePhone($lead, $data['outreach_version'] ?? null);
        if (LiveCall::activeFor($lead)->exists()) {
            throw ValidationException::withMessages(['session_id' => 'Wait for the live call to finish before starting a simulation.']);
        }
        $active = DemoCall::where('actor_id', $actor->id)->whereIn('state', DemoCall::ACTIVE);
        (clone $active)->where('expires_at', '<=', now())->update(['state' => 'expired']);
        if ($active->lockForUpdate()->exists()) {
            throw ValidationException::withMessages(['session_id' => 'You already have an active preview. Reopen the call panel to resume or cancel it.']);
        }
        $cold = empty($data['task_id']) && ActivityQueue::coldCalls()->whereKey($lead->id)->exists();
        if (($data['cold'] ?? false) && ! $cold) {
            throw ValidationException::withMessages(['session_id' => 'This inquiry is no longer in Cold calls. Reload the queue.']);
        }
        $task = null;
        if ($data['task_id'] ?? null) {
            $task = $lead->tasks()->lockForUpdate()->findOrFail($data['task_id']);
            if ($task->kind !== 'call' || $task->state !== 'open' || $task->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'This callback changed. Refresh before starting a demo call.']);
            }
        }
        $call = DemoCall::create([
            'actor_id' => $actor->id, 'lead_id' => $lead->id, 'task_id' => $task?->id, 'task_revision' => $task?->revision,
            'state' => 'started', 'cold' => $cold, 'started_at' => $this->clock->now()->utc(),
            'expires_at' => now()->addMinutes(DemoCall::LIFETIME_MINUTES),
        ]);

        return ['session' => $this->sessionData($call)];
    }

    private function updateCall(Lead $lead, User $actor, string $operation, array $data): array
    {
        $call = DemoCall::where('actor_id', $actor->id)->where('lead_id', $lead->id)
            ->lockForUpdate()->findOrFail($data['session_id']);
        if (! in_array($call->state, DemoCall::ACTIVE, true) || $call->expires_at->lte(now())) {
            throw ValidationException::withMessages(['session_id' => 'This preview expired or ended in another tab. Reopen the panel.']);
        }
        if ($operation === 'cancel') {
            $call->update(['state' => 'canceled']);

            return ['session' => null];
        }
        $now = $this->clock->now();
        if ($operation === 'end' && $call->state === 'started') {
            $call->update(['state' => 'ended', 'ended_at' => $now->utc(), 'duration_seconds' => $call->elapsed()]);

            return ['session' => $this->sessionData($call)];
        }
        if ($operation !== 'finish' || $call->state !== 'ended') {
            throw ValidationException::withMessages(['session_id' => 'End the demo call once before saving its outcome.']);
        }
        $writer = new ActivityWriter($lead, $actor, $data['request_key'], $now);
        $result = $writer->execute('log', $data + [
            'kind' => 'call', 'direction' => 'outbound', 'participant_id' => $actor->id,
            'revision' => $call->task_revision, 'cold' => $call->cold, 'ended_at' => $call->ended_at,
        ], $call->task_id, [
            'Preview' => 'No call was placed',
            'Started' => $call->started_at->setTimezone($now->timezone)->format('M j, Y g:i:s a T'),
            'Ended' => $call->ended_at->setTimezone($now->timezone)->format('M j, Y g:i:s a T'),
            'Duration' => $call->duration_seconds.' seconds',
        ]);
        $call->update(['state' => 'finished', 'interaction_id' => $result['interaction_id']]);

        return $result + ['session_id' => $call->id];
    }

    private function checkQuote(Lead $lead, ?int $id): ?Quote
    {
        if (! $id) {
            return null;
        }
        $quote = $lead->deal?->quotes()->where('status', 'given')->whereKey($id)->first();
        if (! $quote) {
            throw ValidationException::withMessages(['quote_id' => 'Use a given quote for this job.']);
        }

        return $quote;
    }

    /** Only fictional recipients may appear in the simulation ledger. */
    private function recipient(array $outreach): ?string
    {
        if (! $outreach['email']) {
            return null;
        }

        return preg_match('/^[a-z0-9._+-]+@example\.test$/iD', $outreach['email']) ? $outreach['email']
            : 'client-'.$outreach['lead_id'].'-'.substr($outreach['version'], 0, 12).'@example.test';
    }

    private function checkRecipient(Lead $lead, string $recipient): void
    {
        SalesOutreach::ensureAllowed($lead);
        $current = $this->recipient(Outreach::for($lead));
        if (! $current || $current !== $recipient) {
            throw ValidationException::withMessages(['recipient' => $current
                ? 'The recipient changed. Reopen the simulation and review the new address before saving.'
                : 'No current email. Review the contact details before simulating a send.']);
        }
    }

    private function saveDraft(Lead $lead, User $actor, array $data): array
    {
        $values = [
            'recipient' => $data['recipient'], 'subject' => $data['subject'], 'body' => $data['body'],
            'quote_id' => $this->checkQuote($lead, $data['quote_id'] ?? null)?->id,
        ];
        $this->checkRecipient($lead, $data['recipient']);
        $current = EmailDraft::where('lead_id', $lead->id)->where('author_id', $actor->id)->whereNull('sent_interaction_id')
            ->lockForUpdate()->first();
        if ($current?->id !== (isset($data['draft_id']) ? (int) $data['draft_id'] : null) ||
            ($current && $current->revision !== (int) $data['revision'])) {
            throw ValidationException::withMessages(['revision' => 'Another tab changed this draft. Copy your edits before reopening the preview.']);
        }
        $draft = $current ?? new EmailDraft(['lead_id' => $lead->id, 'author_id' => $actor->id]);
        $draft->fill($values + ['revision' => $current ? $current->revision + 1 : 1])->save();

        return ['draft_id' => $draft->id, 'revision' => $draft->revision];
    }

    private function simulateEmail(Lead $lead, User $actor, string $operation, array $data): array
    {
        $draft = EmailDraft::where('lead_id', $lead->id)->where('author_id', $actor->id)->lockForUpdate()->findOrFail($data['draft_id']);
        $reply = $operation === 'reply';
        if ($draft->revision !== (int) $data['revision'] || $reply !== ($draft->sent_interaction_id !== null) || $draft->reply_interaction_id) {
            throw ValidationException::withMessages(['revision' => 'This draft changed or the preview has already been recorded. Reopen to check its status.']);
        }
        if (! $reply) {
            $this->checkRecipient($lead, $draft->recipient);
        }
        $quote = $this->checkQuote($lead, $draft->quote_id);
        $writer = new ActivityWriter($lead, $actor, $data['request_key'], $this->clock->now());
        $result = $writer->execute('log', [
            'kind' => 'email', 'direction' => $reply ? 'inbound' : 'outbound', 'participant_id' => $actor->id,
            'subject' => ($reply ? 'Re: ' : '').$draft->subject,
            'summary' => $reply ? 'Thanks for following up. Could we review the next steps together?' : $draft->body,
            'outcome' => $reply ? 'Simulated reply' : 'Simulated send',
        ], null, array_filter([
            'Preview' => 'No message left the application',
            $reply ? 'Sender' : 'Recipient' => $draft->recipient,
            'Quote' => $quote ? 'Version '.$quote->version : null,
        ]));
        $draft->update([$reply ? 'reply_interaction_id' : 'sent_interaction_id' => $result['interaction_id']]);

        return $result + ['draft_id' => $draft->id, 'revision' => $draft->revision];
    }
}
