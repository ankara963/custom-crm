<?php

namespace App\Support;

use App\Models\Deal;
use App\Models\Lead;
use Illuminate\Validation\ValidationException;

final class DealStages
{
    public const ALL = ['New lead', 'Pending', 'Closed', 'Completed'];

    public static function canQuote(Lead $lead): bool
    {
        return $lead->converted_at && ! $lead->parked_at && in_array($lead->stage, ['New lead', 'Pending'], true);
    }

    /** Present only next steps whose evidence can actually be recorded. */
    public static function present(Deal $deal): void
    {
        $lead = $deal->lead;
        $billing = $deal->billing;
        $salesBlocked = $deal->follow_up_status !== 'active' || $deal->contact->do_not_contact_at;
        $active = $lead->converted_at && ! $lead->parked_at && (! $salesBlocked || $lead->stage === 'Closed');
        $actions = match (true) {
            ! $active => [],
            $lead->stage === 'New lead' => ['Pending'],
            $billing['blocked'] => [],
            $lead->stage === 'Pending' => ['Closed'],
            $lead->stage === 'Closed' && $billing['invoice'] => ['Completed'],
            default => [],
        };
        $lastCall = $lead->events->firstWhere('type', 'call');
        $deal->setAttribute('actions', $actions);
        $deal->setAttribute('needs_review', $active && $lead->stage === 'Pending' && ! $lead->nextTask);
        $deal->setAttribute('calls_stopped', isset($lastCall->changes['Stop attempts']));
        if (! $active || ! self::canQuote($lead) || $deal->accepted_quote_id) {
            $deal->setRelation('draft', null);
        }
    }

    public static function assertCanQuote(Lead $lead): void
    {
        if (! self::canQuote($lead)) {
            throw ValidationException::withMessages(['stage' => 'Only active deals in New lead or Pending can be quoted.']);
        }
    }

    public static function assertCanRequest(Lead $lead, string $target): void
    {
        self::assertCanQuote($lead);
        SalesOutreach::ensureAllowed($lead);
        if ($lead->stage !== 'New lead' || $target !== 'Pending') {
            throw ValidationException::withMessages(['stage' => 'Use a signed agreement or payment to close a Pending deal. Confirm completion separately on Closed work.']);
        }
    }

    /** Called only while recording a given quote under the inquiry lock. */
    public static function markPending(Lead $lead): bool
    {
        self::assertCanQuote($lead);
        if ($lead->stage === 'Pending') {
            return false;
        }

        self::assertCanRequest($lead, 'Pending');
        $lead->stage = 'Pending';
        $lead->version++;
        $lead->save();

        return true;
    }

    /** Called after recording the required billing evidence in the same transaction. */
    public static function advance(Lead $lead, string $target): void
    {
        $previous = ['Closed' => 'Pending', 'Completed' => 'Closed'];
        if (! $lead->converted_at || $lead->parked_at || ($previous[$target] ?? null) !== $lead->stage) {
            throw ValidationException::withMessages(['stage' => 'Only Pending deals may close. Only Closed work may be completed.']);
        }
        $lead->stage = $target;
        $lead->version++;
        $lead->save();
    }
}
