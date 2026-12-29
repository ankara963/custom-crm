<?php

namespace App\Support;

use App\Models\Deal;
use App\Models\Invoice;
use App\Models\Quote;
use App\Models\Receipt;
use App\Models\SampleFile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Called inside the write transaction, after locking the inquiry, deal and quote. */
final class InvoiceLedger
{
    public static function issue(Deal $deal, Quote $quote, User $actor, string $cause, CarbonImmutable $closedAt, ?int $fixtureId = null): Invoice
    {
        $terms = QuoteTerms::recheck($quote);
        $lead = $deal->lead;
        $deal->fill([
            'accepted_quote_id' => $quote->id, 'closed_by' => $actor->id, 'closed_at' => $closedAt, 'close_cause' => $cause,
            'accepted_total_cents' => $terms->cents, 'accepted_service_id' => $deal->service_id, 'accepted_service_name' => $deal->service->name,
            'accepted_source' => $lead->source, 'accepted_broker_id' => $lead->broker_id, 'accepted_broker_name' => $lead->broker?->name,
            'updated_at' => $closedAt,
        ])->save();

        $counter = DB::table('invoice_counters')->where('is_demo', true);
        $counter->increment('last_number');
        $number = $counter->value('last_number');
        if (! $number) {
            throw ValidationException::withMessages(['save' => 'The sample invoice counter is unavailable.']);
        }

        $invoice = Invoice::create([
            ...($fixtureId ? ['id' => $fixtureId] : []),
            'number' => sprintf('SAMPLE-%04d', $number), 'deal_id' => $deal->id,
            'issued_on' => $closedAt->setTimezone(config('leviosa.timezone'))->toDateString(), 'issued_by' => $actor->id,
            'quote_id' => $quote->id, 'quote_version' => $quote->version, 'contact_id' => $deal->contact_id,
            'customer_name' => $deal->contact->name, 'service_name' => $deal->accepted_service_name, 'currency' => 'USD',
            'total_cents' => $terms->cents, 'created_at' => $closedAt, 'updated_at' => $closedAt,
        ]);
        foreach ($terms->rows as $row) {
            $invoice->dues()->create([
                ...($fixtureId ? ['id' => $fixtureId * 1000 + $row['position']] : []),
                ...$row, 'created_at' => $closedAt, 'updated_at' => $closedAt,
            ]);
        }
        if (Schema::hasTable('sample_files')) {
            SampleFile::attachInvoice($invoice);
        }

        return $invoice;
    }

    public static function post(Invoice $invoice, User $actor, int $cents, string $receivedOn, string $reference, string $key, CarbonImmutable $recorded, ?int $fixtureId = null): Receipt
    {
        if ($receivedOn < $invoice->issued_on->toDateString()) {
            throw ValidationException::withMessages(['received_on' => 'Use the invoice issue date or later.']);
        }

        // Even backdated payments must respect receipts already posted at later dates.
        $invoice->setRelation('dues', $invoice->dues()->lockForUpdate()->get());
        $invoice->setRelation('receipts', $invoice->receipts()->with(['actor:id,name', 'allocations'])->lockForUpdate()->get());
        $before = InvoiceSummary::forInvoice($invoice, '9999-12-31');
        $normalizedReference = Str::lower(Str::squish($reference));
        $match = $invoice->receipts->first(fn (Receipt $receipt): bool => $receipt->amount_cents === $cents
            && $receipt->received_on->toDateString() === $receivedOn
            && Str::lower(Str::squish($receipt->reference)) === $normalizedReference);
        $errors = [];
        if ($match) {
            $amount = QuoteTerms::dollars($cents);
            $errors['duplicate_receipt'] = "Receipt #{$match->id} on {$invoice->number} already records {$amount} received on {$receivedOn} with reference {$match->reference}. Recorded by {$match->actor->name}.";
        }
        if ($cents < 1 || $cents > $before['balance_cents']) {
            $maximum = QuoteTerms::dollars($before['balance_cents']);
            $errors['amount'] = "The maximum payment is {$maximum}.";
        }
        if ($before['allocation_review']) {
            $errors['save'] = 'Review the historical payment splits before recording another payment.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $receipt = $invoice->receipts()->create([
            ...($fixtureId ? ['id' => $fixtureId] : []),
            'actor_id' => $actor->id, 'amount_cents' => $cents, 'received_on' => $receivedOn,
            'reference' => $reference, 'request_key' => $key, 'created_at' => $recorded, 'updated_at' => $recorded,
        ]);
        $invoice->unsetRelation('receipts');
        $changes = InvoiceSummary::allocate($invoice)['changes'];
        if (! isset($changes[$receipt->id]) || $invoice->receipts->sum('amount_cents') !== $before['paid_cents'] + $cents) {
            throw ValidationException::withMessages(['save' => 'Payment could not be reconciled. No changes were saved.']);
        }
        self::applySplits($invoice, $actor, $changes, $key, $recorded, $receipt, $fixtureId);

        return $receipt;
    }

    /**
     * Only derived allocations are replaced. The receipt and its issued invoice remain untouched.
     *
     * @param  array<int,array{old:array<int,int>,new:array<int,int>}>  $changes
     */
    public static function applySplits(Invoice $invoice, User $actor, array $changes, string $key, CarbonImmutable $recorded, ?Receipt $added = null, ?int $fixtureId = null): void
    {
        $dueIds = $invoice->dues->pluck('id', 'position');
        $receipts = $invoice->receipts->keyBy('id');
        foreach ($changes as $id => $change) {
            $receipt = $receipts[$id];
            if ($id !== $added?->id) {
                History::record($invoice->deal->lead, $actor, 'payment_reallocated', [
                    'Invoice ID' => $invoice->id, 'Receipt ID' => $id,
                    'Reason' => $added ? 'Backdated receipt #'.$added->id : 'Reviewed reconciliation',
                    'Payment split' => ['old' => self::describeSplit($change['old']), 'new' => self::describeSplit($change['new'])],
                ], $receipt, $key, $recorded);
                $receipt->allocations()->delete();
            }
            foreach ($change['new'] as $position => $cents) {
                $receipt->allocations()->create([
                    ...($fixtureId && $id === $added?->id ? ['id' => $fixtureId * 1000 + $position] : []),
                    'invoice_id' => $invoice->id, 'due_id' => $dueIds[$position], 'amount_cents' => $cents,
                    'created_at' => $recorded, 'updated_at' => $recorded,
                ]);
            }
        }
        $invoice->unsetRelation('receipts');
        if (InvoiceSummary::allocate($invoice)['changes']) {
            throw ValidationException::withMessages(['save' => 'Payment could not be reconciled. No changes were saved.']);
        }
    }

    /** @param array<int,int> $split */
    public static function describeSplit(array $split): string
    {
        $rows = [];
        foreach ($split as $position => $cents) {
            $rows[] = 'Row '.$position.' '.QuoteTerms::dollars($cents);
        }

        return $rows ? implode(', ', $rows) : 'No allocation';
    }
}
