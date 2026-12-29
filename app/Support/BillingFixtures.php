<?php

namespace App\Support;

use App\Models\Deal;
use App\Models\Lead;
use App\Models\LeadEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BillingFixtures
{
    /** Only the two documented historical jobs have evidence of acceptance. */
    public static function import(): void
    {
        DB::transaction(function (): void {
            DB::table('invoice_counters')->insertOrIgnore(['is_demo' => true, 'last_number' => 0]);
            $alex = User::where('demo_account', 'alex')->first();
            if ($alex) {
                self::historicalDeal($alex, 'maya', 1, '2026-12-09 13:00', 30000, [
                    [1, '2026-12-09 13:30', 30000],
                ], '2026-12-15 14:00');
                self::historicalDeal($alex, 'eli', 2, '2027-01-02 11:00', 100000, [
                    [2, '2027-01-02 11:15', 25000],
                    [3, '2027-01-10 10:00', 10000],
                ]);
            }
            Deal::withoutTimestamps(fn () => Deal::whereHas('lead', fn ($leads) => $leads->whereIn('stage', ['Closed', 'Completed']))
                ->whereNull('accepted_quote_id')->update(['billing_gap' => 'Historical billing evidence is missing. Review this deal before recording payments.']));
        });
    }

    /** @param list<array{int,string,int}> $receipts */
    private static function historicalDeal(User $actor, string $key, int $id, string $signed, int $expected, array $receipts, ?string $finished = null): void
    {
        $lead = Lead::where('key', 'demo-'.$key)->where('stage', $finished ? 'Completed' : 'Closed')->first();
        $deal = $lead?->deal;
        $quote = $deal?->currentQuote;
        if (! $deal || $deal->accepted_quote_id || ! $quote || $quote->deal_id !== $deal->id || $quote->status !== 'given'
            || $quote->version !== 1 || $quote->amount_cents !== $expected || ! $deal->contact || ! $deal->service) {
            return;
        }
        $at = CarbonImmutable::parse($signed, config('leviosa.timezone'))->utc();
        if (! $quote->given_at || $quote->given_at->gt($at) || $lead->contact_id !== $deal->contact_id
            || ($lead->broker_id && ! $lead->broker)) {
            return;
        }
        foreach ($finished ? ['Closed', 'Completed'] : ['Closed'] as $stage) {
            if ($lead->events()->where('type', 'updated')->where('changes->Stage->new', $stage)->count() !== 1) {
                return;
            }
        }

        // A damaged legacy quote is an unresolved gap, never evidence for a payment.
        try {
            QuoteTerms::recheck($quote);
        } catch (ValidationException) {
            return;
        }
        $deal->setRelation('lead', $lead);
        $invoice = InvoiceLedger::issue($deal, $quote, $actor, 'signature', $at, $id);
        $signature = $deal->signature()->create([
            'id' => $id, 'reference' => 'Sample agreement '.$key, 'actor_id' => $actor->id,
            'occurred_at' => $at, 'created_at' => $at, 'updated_at' => $at,
        ]);
        $action = 'demo-billing-'.$key;
        self::stage($deal, 'Closed', $action, $id);
        self::event($lead, $actor, $at, $action, 400 + $id, 'signature', $signature, [
            'Reference' => $signature->reference, 'Invoice ID' => $id,
        ]);
        foreach ($receipts as [$receiptId,$date,$cents]) {
            $received = CarbonImmutable::parse($date, config('leviosa.timezone'));
            $receipt = InvoiceLedger::post($invoice, $actor, $cents, $received->toDateString(), 'Sample payment '.$receiptId,
                sprintf('00000000-0000-4000-8000-%012d', $receiptId), $received->utc(), $receiptId);
            self::event($lead, $actor, $received->utc(), $action.'-'.$receiptId, 402 + $receiptId, 'receipt', $receipt, [
                'Amount' => QuoteTerms::dollars($cents), 'Reference' => $receipt->reference, 'Invoice ID' => $id,
            ]);
        }
        if ($finished) {
            $done = CarbonImmutable::parse($finished, config('leviosa.timezone'))->utc();
            $deal->update(['completed_by' => $actor->id, 'completed_at' => $done, 'updated_at' => $done]);
            self::stage($deal, 'Completed', $action.'-completion', $id);
        }
    }

    /** Preserve the ID and timestamp of the existing Phase 1 stage transition. */
    private static function stage(Deal $deal, string $stage, string $action, int $invoice): void
    {
        $event = $deal->lead->events()->where('type', 'updated')->where('changes->Stage->new', $stage)->sole();
        LeadEvent::withoutTimestamps(fn () => $event->update([
            'type' => strtolower($stage), 'source_type' => 'deal', 'source_id' => $deal->id, 'action_id' => $action,
            'changes' => [...$event->changes, 'Invoice ID' => $invoice],
        ]));
    }

    private static function event(Lead $lead, User $actor, CarbonImmutable $at, string $key, int $id, string $type, Model $record, array $changes): void
    {
        LeadEvent::forceCreate([
            ...(! LeadEvent::withoutGlobalScopes()->whereKey($id)->exists() ? ['id' => $id] : []),
            'lead_id' => $lead->id, 'actor_id' => $actor->id, 'occurred_at' => $at, 'created_at' => $at, 'updated_at' => $at,
            'action_id' => $key, 'source_type' => $type, 'source_id' => $record->id, 'type' => $type, 'changes' => $changes,
        ]);
    }
}
