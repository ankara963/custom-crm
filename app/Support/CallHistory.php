<?php

namespace App\Support;

use App\Models\Contact;
use App\Models\Lead;
use App\Models\LiveCall;
use Illuminate\Database\Eloquent\Builder;

final class CallHistory
{
    /** Provider history is never copied into resettable interactions or lead events. */
    public static function forRecord(Lead|Contact $record): array
    {
        $query = LiveCall::current();
        if ($record instanceof Lead) {
            $query->where('lead_id', $record->id)
                ->where(fn (Builder $calls) => $calls->whereNull('contact_id')->orWhere('contact_id', $record->contact_id));
        } else {
            $query->where(fn (Builder $calls) => $calls->where('contact_id', $record->id)
                ->orWhere(fn (Builder $prior) => $prior->whereNull('contact_id')
                    ->whereIn('lead_id', $record->leads()->select('id'))));
        }

        return $query->latest('id')->get()->map(function (LiveCall $call): array {
            $data = $call->summary();

            return [
                'id' => 'dialer-'.$call->id, 'type' => 'call', 'actor_id' => $call->actor_id,
                'actor' => $data['actor'], 'lead_id' => $call->lead_id,
                'contact_id' => $call->contact_id, 'deal_id' => $call->deal_id,
                'source_type' => 'dialer', 'source_id' => $call->id,
                'occurred_at' => $call->started_at->toISOString(), 'created_at' => $call->created_at->toISOString(),
                'changes' => array_filter([
                    'Origin' => 'Dialer', 'Direction' => 'outbound', 'Sender' => $call->caller,
                    'Recipient' => $call->recipient, 'Customer number' => $call->phone, 'Outcome' => $data['outcome'],
                    'Participant' => $call->caller, 'Note' => $call->notes,
                ], fn ($value) => $value !== null),
                'call' => $data,
            ];
        })->all();
    }
}
