<?php

namespace App\Support;

use App\Models\Interaction;
use App\Models\Lead;
use App\Models\LiveCall;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/** One action under the receipt transaction with its inquiry locked first. */
final readonly class ActivityWriter
{
    public function __construct(
        private Lead $lead,
        private User $actor,
        private string $requestKey,
        private CarbonImmutable $now,
    ) {}

    /** @return array{interaction_id:?int,task_id:?int,next_task_id:?int} */
    public function execute(string $action, array $data, ?int $taskId, array $preview = []): array
    {
        $interaction = $replacement = null;
        $task = $taskId ? $this->lockOpenTask($taskId, $data['revision']) : null;
        if ($this->lead->parked_at && ($data['kind'] ?? null) !== 'note') {
            throw ValidationException::withMessages(['revision' => 'This inquiry is parked. Restore it before working on activities.']);
        }
        // Even an inbound log could consume a deferred callback if attached to that task.
        if ($task?->kind === 'call' || $task?->sales_follow_up || ($data['direction'] ?? null) === 'outbound') {
            SalesOutreach::ensureAllowed($this->lead);
        }
        if (($data['cold'] ?? false) && ($data['kind'] !== 'call'
            || ! ActivityQueue::coldCalls()->whereKey($this->lead->id)->exists()
            || LiveCall::activeFor($this->lead)->exists())) {
            $this->stale('This inquiry is no longer available for a first call.');
        }

        if ($action === 'schedule') {
            $task = $this->schedule($data);
        } elseif ($action === 'log') {
            $interaction = $this->log($data, $task, $preview);
            if ($task) {
                $this->finish($task, $interaction->outcome, $interaction->occurred_at->toImmutable());
            }
            if (($data['next'] ?? null) === 'callback') {
                $replacement = $this->schedule($data, $task, $interaction->occurred_at->toImmutable());
            }
        } else {
            $this->change($task, $action, $data);
        }

        if ($task || $replacement) {
            $this->lead->increment('version');
            NextAction::sync($this->lead);
        }

        return ['interaction_id' => $interaction?->id, 'task_id' => $task?->id, 'next_task_id' => $replacement?->id];
    }

    private function lockOpenTask(int $id, int $revision): Task
    {
        $task = $this->lead->tasks()->lockForUpdate()->findOrFail($id);
        if ($task->state !== 'open' || (int) $task->revision !== $revision) {
            $this->stale('This task changed. Its current state is '.$task->state.'.');
        }
        if ($task->kind === 'call' && LiveCall::current()->where('task_id', $task->id)->whereNull('ended_at')->exists()) {
            $this->stale('This callback is already in progress.');
        }

        return $task;
    }

    private function stale(string $message): never
    {
        $last = $this->lead->interactions()->where('kind', 'call')->latest('occurred_at')->latest('id')->first();
        if ($last) {
            $message .= ' Last call — '.$last->outcome.', '.$this->display($last->occurred_at).'.';
        }

        throw ValidationException::withMessages(['revision' => $message.' Reload to see the latest work.']);
    }

    private function log(array $data, ?Task $task, array $preview): Interaction
    {
        if ($task && $task->kind !== 'call') {
            throw ValidationException::withMessages(['revision' => 'A general task cannot be logged as a call.']);
        }
        $note = $data['kind'] === 'note';
        $participant = $note ? null : $this->staff($data['participant_id'], 'participant_id');
        $when = match (true) {
            $note => $this->now->utc(),
            (bool) $preview => $data['ended_at'] ?? $this->now->utc(),
            default => LocalTime::parse($data['occurred_at'], $data['occurred_offset'] ?? null),
        };
        if ($when->gt($this->now)) {
            throw ValidationException::withMessages(['occurred_at' => 'An interaction cannot be in the future.']);
        }
        $interaction = $this->lead->interactions()->create([
            'task_id' => $task?->id, 'kind' => $data['kind'], 'direction' => $data['direction'] ?? null,
            'subject' => $data['subject'] ?? $task?->subject, 'outcome' => $data['outcome'] ?? null,
            'summary' => $data['summary'] ?? null, 'participant_id' => $participant?->id, 'occurred_at' => $when,
            'recorded_by' => $this->actor->id, 'origin' => $preview ? 'simulated' : 'manual',
            'created_at' => $this->now->utc(), 'updated_at' => $this->now->utc(),
        ]);
        $details = $preview;
        if (! $note) {
            $inbound = $interaction->direction === 'inbound';
            $details[$inbound ? 'Recipient' : 'Sender'] = $participant->name;
            // Snapshot both sides when logged. Preserve a simulated email's fictional destination.
            $person = Outreach::for($this->lead);
            $details[$inbound ? 'Sender' : 'Recipient'] ??= $person['name'] ?? $this->lead->name;
            if ($interaction->kind === 'call') {
                $details['Customer number'] = $person['phone'];
            }
        }
        History::record($this->lead, $this->actor, $interaction->kind, array_filter([
            'Origin' => $preview ? 'Simulated' : 'Manual',
            ...$details,
            'Outcome' => $interaction->outcome, 'Direction' => $interaction->direction,
            'Participant' => $participant?->name, 'Subject' => $interaction->subject,
            $note ? 'Note' : 'Summary' => $interaction->summary,
            'Stop attempts' => $data['reason'] ?? null,
        ], fn ($value) => $value !== null), $interaction, $this->requestKey, $when);

        return $interaction;
    }

    private function schedule(array $data, ?Task $previous = null, ?CarbonImmutable $attemptedAt = null): Task
    {
        if ($data['kind'] === 'call') {
            Outreach::requirePhone($this->lead);
        }
        $assignee = $this->staff($data['assignee_id']);
        $due = $this->due($data);
        $task = $this->lead->tasks()->create([
            'kind' => $data['kind'], 'subject' => $data['subject'] ?? 'Call '.$this->lead->name,
            'assignee_id' => $assignee->id, 'due_at' => $due, 'state' => 'open',
            'previous_task_id' => $previous?->id,
        ]);
        History::record($this->lead, $this->actor, 'task_scheduled', [
            'Subject' => $task->subject, 'Assignee' => $assignee->name, 'Due' => $this->display($due),
        ], $task, $this->requestKey, $attemptedAt);

        return $task;
    }

    private function change(Task $task, string $action, array $data): void
    {
        if ($action === 'complete') {
            if ($task->kind === 'call') {
                throw ValidationException::withMessages(['revision' => 'Log the outcome to complete this call.']);
            }
            $this->finish($task, $data['disposition'] ?? 'Completed', $this->now);

            return;
        }
        if ($action === 'reschedule') {
            if ($task->kind === 'call') {
                Outreach::requirePhone($this->lead);
            }
            $due = $this->due($data);
            if ($task->due_at?->equalTo($due)) {
                throw ValidationException::withMessages(['due_at' => 'Choose a different due date or time.']);
            }
            $changes = ['Due' => ['old' => $this->display($task->due_at), 'new' => $this->display($due)]];
            $task->due_at = $due;
            $type = 'task_rescheduled';
        } elseif ($action === 'reassign') {
            $assignee = $this->staff($data['assignee_id']);
            if ($task->assignee_id === $assignee->id) {
                throw ValidationException::withMessages(['assignee_id' => 'Choose another assignee.']);
            }
            $changes = ['Assignee' => ['old' => $task->assignee->name, 'new' => $assignee->name]];
            $task->assignee_id = $assignee->id;
            $type = 'task_reassigned';
        } else {
            $task->state = 'canceled';
            $task->canceled_at = $this->now->utc();
            $task->disposition = $data['reason'];
            $changes = ['Reason' => $data['reason']];
            $type = 'task_canceled';
        }
        $task->revision++;
        $task->save();
        History::record($this->lead, $this->actor, $type, ['Subject' => $task->subject, 'Assignee' => $task->assignee->name, ...$changes], $task, $this->requestKey);
    }

    private function finish(Task $task, string $outcome, CarbonImmutable $when): void
    {
        $task->state = 'completed';
        $task->completed_at = $when->utc();
        $task->disposition = $outcome;
        $task->revision++;
        $task->save();
        History::record($this->lead, $this->actor, 'task_completed', [
            'Subject' => $task->subject, 'Outcome' => $outcome, 'Assignee' => $task->assignee->name,
        ], $task, $this->requestKey, $when);
    }

    private function due(array $data): CarbonImmutable
    {
        $due = LocalTime::parse($data['due_at'], $data['due_offset'] ?? null, 'due_at');
        if ($due->lte($this->now)) {
            throw ValidationException::withMessages(['due_at' => 'Choose a time after the current demo time.']);
        }

        return $due;
    }

    private function staff(int $id, string $field = 'assignee_id'): User
    {
        $user = User::whereNotNull('demo_account')->where('active', true)->find($id);
        if (! $user) {
            throw ValidationException::withMessages([$field => 'Select an active team member.']);
        }

        return $user;
    }

    private function display(?CarbonInterface $date): ?string
    {
        return $date?->copy()->setTimezone($this->now->timezone)->format('M j, Y g:i a T');
    }
}
