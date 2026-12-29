<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\LeadEvent;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

final class History
{
    public static function record(Lead $lead, User $actor, string $type, array $changes, Model $source, string $actionId, ?CarbonInterface $at = null): LeadEvent
    {
        $recorded = app(BusinessClock::class)->now()->utc();
        $event = $lead->events()->make([
            'actor_id' => $actor->id, 'type' => $type, 'changes' => $changes,
            'source_type' => Str::lower(class_basename($source)), 'source_id' => $source->getKey(),
            'action_id' => $actionId, 'occurred_at' => ($at ?? $recorded)->toImmutable()->utc(),
        ]);
        $event->created_at = $recorded;
        $event->updated_at = $recorded;
        $event->save();

        return $event;
    }
}
