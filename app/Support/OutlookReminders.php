<?php

namespace App\Support;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final readonly class OutlookReminders
{
    public function __construct(private OutlookHistory $history) {}

    public function schedule(User $actor, int $eventId, string $deadline): array
    {
        return DB::transaction(function () use ($actor, $eventId, $deadline): array {
            $event = $this->history->events()->where('actor_id', $actor->id)->where('direction', 'outbound')
                ->whereIn('outcome', ['accepted', 'sent'])->where('id', $eventId)->lockForUpdate()->first();
            abort_unless($event, 404);
            $identity = ['actor_id' => $actor->id, 'event_id' => $eventId];
            $due = CarbonImmutable::parse($deadline)->utc();
            $now = now()->utc();
            DB::table('outlook_reminders')->insertOrIgnore($identity + [
                'deadline' => $due, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $reminder = DB::table('outlook_reminders')->where($identity)->sole();
            if ($reminder->deadline !== $due->toDateTimeString() || $reminder->dismissed_at) {
                throw new OutlookException(409, 'already_scheduled', 'A reminder already exists for this send.');
            }

            return ['state' => 'waiting', 'deadline' => $due->toISOString()];
        });
    }

    private function active(User $actor): Builder
    {
        return DB::table('outlook_reminders')->where('actor_id', $actor->id)->whereNull('dismissed_at')
            ->whereIn('event_id', $this->history->events()->select('id')->where('actor_id', $actor->id));
    }

    public function dismiss(User $actor, int $id): array
    {
        abort_unless($this->active($actor)->where('id', $id)->update(['dismissed_at' => now()->utc()]), 404);

        return ['dismissed' => true];
    }

    /** Derive a private reminder from current sync evidence. A late reply clears it without creating a task or sending mail. */
    public function due(User $actor): array
    {
        $now = CarbonImmutable::now('UTC');
        $sync = $this->history->syncState();
        $last = $sync['last_success'] ? CarbonImmutable::parse($sync['last_success']) : null;
        $due = $this->active($actor)->where('deadline', '<=', $now)->orderBy('deadline')->get();
        $events = $this->history->events()->whereIn('id', $due->pluck('event_id'))->get()->keyBy('id');
        $replies = $this->history->events()->where('direction', 'inbound')->whereIn('conversation_key', $events->pluck('conversation_key')->filter())
            ->get()->groupBy('conversation_key');

        $items = [];
        foreach ($due as $reminder) {
            $event = $events->get($reminder->event_id);
            if (! $event) {
                continue;
            }
            foreach ($replies->get($event->conversation_key, []) as $reply) {
                if ($reply->peer_key === $event->peer_key && $reply->lead_id === $event->lead_id
                    && $reply->contact_id === $event->contact_id && $reply->deal_id === $event->deal_id
                    && $reply->occurred_at >= $event->occurred_at) {
                    continue 2;
                }
            }
            $deadline = CarbonImmutable::parse($reminder->deadline, 'UTC');
            $verified = $event->outcome === 'sent' && $event->conversation_key && ! $sync['failed'] && $last
                && $last->gte($deadline) && $last->gte($now->subMinutes(10));
            $items[] = [
                'id' => $reminder->id, 'name' => Crypt::decryptString($event->customer_name),
                'deadline' => $deadline->toISOString(), 'state' => $verified ? 'no_reply' : 'uncertain',
                'url' => $event->deal_id ? '/deals/'.$event->deal_id : ($event->lead_id ? '/leads/'.$event->lead_id : '/contacts/'.$event->contact_id),
            ];
        }

        return $items;
    }
}
