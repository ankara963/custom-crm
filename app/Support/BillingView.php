<?php

namespace App\Support;

use App\Models\Deal;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

final readonly class BillingView
{
    public const RELATIONS = ['dues', 'receipts.actor', 'receipts.allocations'];

    public function __construct(private BusinessClock $clock) {}

    public function invoices(): Builder
    {
        return Invoice::query()->whereHas('deal.lead')->whereHas('deal.contact')
            ->whereHas('deal', fn (Builder $query) => $query->whereColumn('deals.contact_id', 'invoices.contact_id'))
            ->where('issued_on', '<=', $this->clock->now()->toDateString());
    }

    /** Return only display data. Keep allocations and references on the invoice itself. */
    public function invoice(Invoice $invoice, bool $detail = false): ?array
    {
        $summary = InvoiceSummary::forInvoice($invoice, $this->clock->now()->toDateString());
        if ($summary === null) {
            return null;
        }

        return $invoice->only(['id', 'number', 'customer_name', 'contact_id', 'service_name', 'quote_id', 'quote_version', 'deal_id'])
            + ['issued_on' => $invoice->issued_on->toDateString()]
            + ($detail ? $summary : Arr::except($summary, ['dues', 'receipts']));
    }

    /** All acceptance and completion entry points review the same version and schedule. */
    public function deal(Deal $deal, ?array $invoice = null): array
    {
        $deal->loadMissing(['lead', 'contact', 'service', 'currentQuote.rows', 'signature']);
        if ($invoice === null) {
            $deal->loadMissing(['invoice.dues', 'invoice.receipts.actor', 'invoice.receipts.allocations']);
            if ($deal->invoice && $deal->invoice->contact_id === $deal->contact_id) {
                $invoice = $this->invoice($deal->invoice);
            }
        }
        $quote = $deal->currentQuote;
        $valid = $quote && $quote->deal_id === $deal->id && $quote->status === 'given';
        $unresolved = $deal->billing_gap || ($deal->accepted_quote_id && ! $invoice);

        return [
            'id' => $deal->id, 'stage' => $deal->lead->stage,
            'do_not_contact' => $deal->contact->do_not_contact_at !== null,
            'customer' => $invoice['customer_name'] ?? $deal->contact->name,
            'service' => $invoice['service_name'] ?? $deal->service->name,
            'blocked' => (bool) ($deal->lead->parked_at || ! $valid || $unresolved || $quote?->declined_at
                || (! $invoice && ($deal->follow_up_status !== 'active' || $deal->contact->do_not_contact_at))),
            'gap' => $deal->billing_gap,
            'closed_at' => $deal->closed_at, 'close_cause' => $deal->close_cause,
            'completed_at' => $deal->completed_at, 'completion_note' => $deal->completion_note,
            'signed' => $deal->signature !== null,
            'invoice' => $invoice ? Arr::except($invoice, ['dues', 'receipts']) : null,
            'quote' => $valid ? [
                ...$quote->only(['id', 'version', 'given_at', 'amount_cents']),
                'rows' => $quote->rows->map(fn ($row) => $row->only('kind', 'amount_cents', 'position') + ['due_date' => $row->due_date->toDateString()]),
            ] : null,
        ];
    }
}
