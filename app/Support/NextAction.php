<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\Task;
use Illuminate\Validation\ValidationException;

final class NextAction
{
    /** Import once using the original intake event, even if the projection changes later. */
    public static function migrateEntries(): void
    {
        $leads = Lead::whereNotNull('next_action')->whereDoesntHave('tasks')->orderBy('id')->get();
        foreach ($leads as $lead) {
            $event = $lead->events()->where('type', 'created')->oldest('id')->first();
            $key = 'intake-'.$lead->id.'-'.($event?->id ?? $lead->key);
            if (filled($lead->next_action)) {
                $date = $lead->next_action_date?->toDateString() ?? $lead->entered_at->setTimezone(config('leviosa.timezone'))->toDateString();
                Task::create([
                    'id' => $lead->id + 1, 'migration_key' => $key, 'lead_id' => $lead->id, 'kind' => 'task',
                    'subject' => $lead->next_action, 'due_at' => LocalTime::parse($date.'T17:00'),
                    'assignee_id' => $lead->owner_id, 'state' => $lead->parked_at ? 'paused' : 'open',
                    'created_at' => $event?->occurred_at ?? $lead->entered_at, 'updated_at' => $lead->updated_at,
                ]);
            }
            if (! $lead->parked_at) {
                Lead::withoutTimestamps(fn () => self::sync($lead));
            }
        }
    }

    /** Maintain the Phase 1 list columns as a projection, never as an independent reminder. */
    public static function sync(Lead $lead): void
    {
        $first = $lead->nextTask()->first();
        $lead->next_action = $first?->subject;
        $lead->next_action_date = $first?->due_at->setTimezone(config('leviosa.timezone'))->toDateString();
        if ($lead->isDirty(['next_action', 'next_action_date'])) {
            $lead->save();
        }
        $lead->unsetRelation('nextTask');
    }

    public static function write(Lead $lead, ?string $subject, ?string $day, bool $new = false): ?Task
    {
        $current = $new ? null : $lead->nextTask()->lockForUpdate()->first();
        if ($current && ($current->kind === 'call' || $current->sales_follow_up)) {
            throw ValidationException::withMessages(['next_action' => 'Change this scheduled call from Open activities.']);
        }
        if (blank($subject)) {
            $current?->update(['state' => 'canceled', 'disposition' => 'Removed during lead edit',
                'canceled_at' => app(BusinessClock::class)->now()->utc(), 'revision' => $current->revision + 1]);
        } else {
            $now = app(BusinessClock::class)->now();
            $date = $day ?? $now->toDateString();
            $due = LocalTime::parse($date.'T17:00', null, 'next_action_date');
            if ($current && $day === $current->due_at->setTimezone(config('leviosa.timezone'))->toDateString()) {
                $due = $current->due_at;
            } elseif ($due->lte($now)) {
                if ($date !== $now->toDateString()) {
                    throw ValidationException::withMessages(['next_action_date' => 'Choose today or a later date.']);
                }
                $due = $now->addHour()->utc();
            }
            if ($current) {
                $current->update(['subject' => $subject, 'due_at' => $due, 'revision' => $current->revision + 1]);
            } else {
                $current = $lead->tasks()->create(['kind' => 'task', 'subject' => $subject, 'assignee_id' => $lead->owner_id, 'due_at' => $due]);
            }
        }
        self::sync($lead);

        return $current;
    }
}
