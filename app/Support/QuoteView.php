<?php

namespace App\Support;

use App\Models\Quote;

final class QuoteView
{
    public const INVOICE = 'deal.invoice:id,deal_id,quote_id,contact_id,issued_on';

    public static function state(Quote $quote): string
    {
        $job = $quote->deal;

        return match (true) {
            $quote->declined_at !== null => 'declined',
            $job->accepted_quote_id === $quote->id => 'accepted',
            $job->accepted_quote_id !== null || ! DealStages::canQuote($job->lead) => 'superseded',
            $quote->status === 'draft' => 'draft',
            $job->current_quote_id === $quote->id => 'given',
            default => 'superseded',
        };
    }

    public static function describe(Quote $quote): void
    {
        $state = self::state($quote);
        $job = $quote->deal;
        $invoice = $state === 'accepted' ? $job->invoice : null;
        $quote->setAttribute('display_state', $state);
        $quote->setAttribute('invoice_id', $invoice && $invoice->quote_id === $quote->id
            && $invoice->contact_id === $job->contact_id
            && $invoice->issued_on->toDateString() <= app(BusinessClock::class)->now()->toDateString()
            ? $invoice->id : null);
        $job->makeHidden('invoice');
    }
}
