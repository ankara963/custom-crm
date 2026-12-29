<?php

namespace App\Models;

use App\Support\DemoDataset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class LiveCall extends Model
{
    public const OUTCOMES = [
        'starting' => 'Starting', 'ringing' => 'Ringing', 'connected' => 'Connected',
        'unknown' => 'Awaiting provider confirmation', 'completed' => 'Completed',
        'no_answer' => 'No answer', 'busy' => 'Busy', 'failed' => 'Failed',
    ];

    public const FINAL_STATES = ['completed', 'no_answer', 'busy', 'failed'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime', 'connected_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime', 'end_requested_at' => 'immutable_datetime',
            'followed_up_at' => 'immutable_datetime',
        ];
    }

    /** @return Builder<LiveCall> */
    public static function current(): Builder
    {
        return self::query()->where('generation', DemoState::select('generation')->where('target', DemoDataset::TARGET));
    }

    /** @return Builder<LiveCall> */
    public static function activeFor(Lead|Collection $records, ?int $actorId = null): Builder
    {
        $leads = $records instanceof Lead ? collect([$records]) : $records;
        $contacts = $leads->pluck('contact_id')->filter()->unique();

        return self::current()->whereNull('ended_at')->where(function (Builder $calls) use ($leads, $contacts, $actorId): void {
            $calls->whereIn('lead_id', $leads->pluck('id'));
            if ($actorId) {
                $calls->orWhere('actor_id', $actorId);
            }
            if ($contacts->isNotEmpty()) {
                // A call started before conversion has no contact snapshot. Match it as in CallHistory.
                $calls->orWhereIn('contact_id', $contacts)
                    ->orWhere(fn (Builder $prior) => $prior->whereNull('contact_id')
                        ->whereIn('lead_id', Lead::select('id')->whereIn('contact_id', $contacts)));
            }
        });
    }

    public function summary(): array
    {
        return $this->only('id', 'lead_id', 'contact_id', 'deal_id', 'task_id', 'caller', 'recipient', 'phone',
            'state', 'started_at', 'connected_at', 'ended_at', 'notes', 'callback_task_id', 'followed_up_at') + [
                'actor' => ['id' => $this->actor_id, 'name' => $this->caller],
                'outcome' => self::OUTCOMES[$this->state],
                'can_end' => auth()->id() === $this->actor_id && ! $this->ended_at && ! $this->end_requested_at && $this->provider_id !== null,
            ];
    }
}
