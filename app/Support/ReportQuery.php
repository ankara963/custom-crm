<?php

namespace App\Support;

use App\Models\Broker;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class ReportQuery
{
    private const STAGES = ['created' => 'New lead', 'pending' => 'Pending', 'closed' => 'Closed', 'completed' => 'Completed'];

    public function __construct(private BusinessClock $clock) {}

    /** Each cell is the sum of the very same contributions that appear in its drill-down. */
    public function run(User $viewer, array $input = [], bool $management = false): array
    {
        Gate::forUser($viewer)->authorize('admin');
        $filters = ReportFilters::parse($input, $this->clock->now());
        $query = $filters->query;
        $view = $query['view'];
        $columns = $this->columns($view);
        $metric = $query['metric'] ?? null;
        if ($metric !== null && ! isset($columns[$metric])) {
            throw ValidationException::withMessages(['metric' => 'Choose a measure available in this report.']);
        }

        $zeros = array_fill_keys(array_keys($columns), 0);
        $totals = $zeros;
        $groups = [];
        $records = [];
        $missing = false;
        $allocationReview = false;
        $countedContacts = [];
        $qaLead = $query['scope'] === 'walkthrough' ? null : $this->qaLeadId();
        foreach ($this->inquiries($filters, $qaLead) as $lead) {
            $dimension = $this->dimension($lead, $filters);
            if (! $dimension) {
                continue;
            }
            [$key, $label, $context] = $dimension;
            foreach ($this->facts($lead, $filters) as $measure => $fact) {
                if ($measure === 'allocation_review') {
                    $allocationReview = true;

                    continue;
                }
                if (! isset($columns[$measure])) {
                    continue;
                }
                $groups[$key] ??= ['key' => (string) $key, 'name' => $label, 'values' => $zeros];
                if ($fact === null) {
                    $missing = true;
                    $groups[$key]['values'][$measure] = $totals[$measure] = null;

                    continue;
                }
                // A customer may have several inquiries and belong to more than one service.
                $alreadyCounted = false;
                if ($measure === 'do_not_contact') {
                    $contactId = $fact['id'];
                    if (isset($countedContacts[$contactId][$key])) {
                        continue;
                    }
                    $alreadyCounted = isset($countedContacts[$contactId]);
                    $countedContacts[$contactId][$key] = true;
                }
                if (isset($groups[$key]['values'][$measure])) {
                    $groups[$key]['values'][$measure] += $fact['value'];
                }
                if (! $alreadyCounted && isset($totals[$measure])) {
                    $totals[$measure] += $fact['value'];
                }
                if ($measure === $metric && (isset($query['group']) ? $query['group'] === (string) $key : ! $alreadyCounted)) {
                    $records[] = $fact + $context + ['lead_id' => $lead->id, 'name' => $lead->name];
                }
            }
        }

        // Keep inactive historical groups and show zeroes for directory entries with no activity in the period.
        if ($groups && ! isset($query['source']) && ! isset($query['service']) && in_array($view, ['broker', 'service'], true)) {
            $directory = $view === 'broker' ? Broker::query() : Service::query();
            foreach ($directory->get(['id', 'name']) as $entry) {
                $groups[$entry->id] ??= ['key' => (string) $entry->id, 'name' => $entry->name, 'values' => $zeros];
            }
        }
        $selected = isset($query['group']) ? ($groups[$query['group']] ?? null) : ['name' => 'All groups', 'values' => $totals];
        $detail = null;
        $base = Arr::except($query, ['metric', 'group', 'page', 'summary_page']);
        $link = static fn (array $params): string => route('reports.index', $params, false);
        if ($metric !== null) {
            $value = $selected['values'][$metric] ?? null;
            $detail = [
                'metric' => $metric, 'group' => $selected['name'] ?? 'No matching group', 'value' => $value,
                'back' => $link($base + ['page' => $query['summary_page'] ?? null]), 'records' => $value === null ? [] : $records,
            ];
        }
        $rows = collect(array_values($groups))->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
        if ($management) {
            // Filter across all brokers before selecting the Home breakdown.
            $rows = $rows->filter(fn (array $row): bool => $row['values']['won'] || $row['values']['cash'])
                ->sortByDesc('values.booked')->values();
        }
        $count = $detail ? count($detail['records']) : $rows->count();
        $pages = max(1, (int) ceil($count / 15));
        $page = min($pages, (int) ($query['page'] ?? 1));
        if ($detail) {
            $detail['records'] = array_slice($detail['records'], ($page - 1) * 15, 15);
        }

        return [
            'filters' => $base, 'period' => $filters->period(), 'title' => ReportFilters::VIEWS[$view],
            'has_qa_sale' => $qaLead !== null,
            'grouping' => match ($view) {
                'broker' => 'Broker at close', 'service' => 'Service at close', 'collections' => 'Customer', default => 'Current service',
            },
            'columns' => $columns, 'totals' => $totals, 'missing' => $missing, 'allocation_review' => $allocationReview, 'detail' => $detail,
            'rows' => $detail ? [] : $rows->forPage($page, 15)->values()->all(),
            'page' => $page, 'pages' => $pages, 'count' => $count,
        ];
    }

    /** @return array<string, array{label:string,unit:string,definition:string}> */
    private function columns(string $view): array
    {
        $column = static fn (string $label, string $unit, string $definition): array => compact('label', 'unit', 'definition');
        if (in_array($view, ['pipeline', 'entries'], true)) {
            $snapshot = $view === 'pipeline';
            $columns = [];
            foreach (self::STAGES as $key => $name) {
                $columns[$key] = $column($name, 'inquiry', $snapshot
                    ? "Non-parked inquiries currently at {$name}, including converted jobs."
                    : "Inquiries entering {$name} in this period, counted once for this stage.");
            }
            if ($snapshot) {
                $columns['active'] = $column('Non-parked inquiries', 'inquiry', 'Includes converted and completed work. Each inquiry counts once.');
                $columns['parked'] = $column('Parked', 'inquiry', 'Paused inquiries at the current demo time, excluded from stage totals.');
                $columns['open_deals'] = $column('Open deals', 'deal', 'Active jobs before acceptance, including reopened jobs awaiting a new quote.');
                $columns['open'] = $column('Open pipeline', 'cents', 'Current quotes given on active, unaccepted jobs. Excludes paused work and customers who requested no contact.');
                $columns['lost'] = $column('Lost value', 'cents', 'Current quotes on declined jobs. This value is excluded from booked sales.');
                $columns['deferred'] = $column('Deferred value', 'cents', 'Current quotes on postponed jobs until their follow-up is due.');
                $columns['do_not_contact'] = $column('Do not contact', 'contact', 'Distinct customers with a contact restriction. Each counts once per service and once in the grand total.');
            } else {
                $columns['entries'] = $column('Entries', 'entry', 'Each inquiry counts once per stage entered. Conversion alone adds no entry.');
            }

            return $columns;
        }
        $measures = $view === 'collections'
            ? ['receipts' => $column('Receipts', 'receipt', 'Individual payments received in this period, even on older sales.')]
            : ['won' => $column('Won jobs', 'deal', 'First acceptances during the period, including jobs completed later.'),
                'booked' => $column('Booked', 'cents', 'Agreed price at first acceptance. Each deal contributes once, regardless of payment.')];

        $measures += [
            'cash' => $column('Cash collected', 'cents', 'Receipts dated in the period. A payment split across installments counts once.'),
            'outstanding' => $column('Outstanding', 'cents', 'Invoice totals less all payments through the end date, including completed work.'),
            'overdue' => $column('Overdue', 'cents', 'Unpaid amounts due before the end date. Amounts due that day are still current.'),
        ];
        if ($view !== 'collections') {
            $measures['completed'] = $column('Completed', 'inquiry', 'Jobs marked complete during the period, regardless of balance.');
        }

        return $measures;
    }

    private function qaLeadId(): ?int
    {
        // Verify immutable evidence strictly even on a case-insensitive MySQL connection.
        $invoice = Invoice::where('number', 'SAMPLE-0001')->first(['id', 'deal_id', 'number', 'customer_name']);
        if ($invoice?->number !== 'SAMPLE-0001' || $invoice->customer_name !== 'QA Riley Demo') {
            return null;
        }
        $reference = 'QA-QUARTZ71-DEP';
        if (! $invoice->receipts()->where('reference', $reference)->pluck('reference')->containsStrict($reference)) {
            return null;
        }

        return $invoice->deal()->whereHas('lead')->value('lead_id');
    }

    private function inquiries(ReportFilters $filters, ?int $qaLead): iterable
    {
        $query = Lead::query()->orderBy('id')
            ->when($filters->query['scope'] === 'exclude_qa' && $qaLead, fn ($q) => $q->whereKeyNot($qaLead))
            ->when($filters->query['scope'] === 'walkthrough', fn ($q) => $q->whereIn('walkthrough_key', ['maya', 'eli', 'jo', 'rae']));
        if ($filters->workload()) {
            $query->with(['broker:id,name', 'service:id,name', 'deal.service:id,name']);
            if ($filters->query['view'] === 'entries') {
                $query->with(['deal:id,lead_id,service_id', 'events' => fn ($events) => $events->select(['id', 'lead_id', 'type', 'occurred_at'])
                    ->whereIn('type', array_keys(self::STAGES))->where('occurred_at', '>=', $filters->start)
                    ->where('occurred_at', '<', $filters->until)->orderBy('occurred_at')->orderBy('id')]);
            } else {
                $query->with([
                    'contact:id,name,do_not_contact_at',
                    'deal:id,name,lead_id,contact_id,service_id,current_quote_id,accepted_quote_id,follow_up_status,follow_up_at',
                    'deal.currentQuote:id,deal_id,status,amount_cents,declined_at',
                ]);
            }
        } else {
            $query->whereIn('stage', ['Closed', 'Completed'])->with([
                'deal.contact:id,name', 'deal.invoice.dues', 'deal.invoice.receipts.actor:id,name', 'deal.invoice.receipts.allocations',
            ]);
        }

        return $query->lazyById(200);
    }

    /** Use today's workload fields only for operational views. Sales never follow a reassignment. */
    private function dimension(Lead $lead, ReportFilters $filters): ?array
    {
        $query = $filters->query;
        $currentService = $filters->workload() ? $lead->deal?->service : null;
        $deal = $filters->workload() ? null : $lead->deal;
        $source = $deal?->accepted_source ?? $lead->source;
        $broker = $source === 'broker' ? ($deal?->accepted_broker_id ?? $lead->broker_id) : $source;
        $service = $deal?->accepted_service_id ?? $currentService?->id ?? $lead->service_id;
        if ((isset($query['source']) && $query['source'] !== (string) $broker) ||
            (isset($query['service']) && (int) $query['service'] !== $service)) {
            return null;
        }
        $referral = $source === 'broker' ? ($deal?->accepted_broker_name ?? $lead->broker?->name ?? 'Unavailable') : ucfirst($source);
        $serviceName = $deal?->accepted_service_name ?? $currentService?->name ?? $lead->service?->name ?? 'Unassigned';
        [$key,$label] = match ($query['view']) {
            'broker' => [$broker, $referral],
            'collections' => [$deal?->contact_id, $deal?->contact?->name ?? $lead->name],
            default => [$service, $serviceName],
        };

        return [$key ?? 'unassigned', $label, ['broker' => $referral, 'service' => $serviceName]];
    }

    /** @return \Generator<string, array> Count reopened jobs even while they await a replacement quote. */
    private function opportunities(Lead $lead, string $today): \Generator
    {
        $deal = $lead->deal;
        if (! $deal || ! DealStages::canQuote($lead) || $deal->accepted_quote_id || ! $lead->contact || $deal->contact_id !== $lead->contact_id) {
            return;
        }
        $metric = match ($deal->follow_up_status) {
            'declined' => 'lost',
            'postponed' => 'deferred',
            'active' => SalesOutreach::blocked($lead) ? null : 'open',
            default => null,
        };
        $job = ['id' => $deal->id, 'url' => '/deals/'.$deal->id, 'date' => $today, 'reference' => $deal->name];
        if ($metric === 'open') {
            yield 'open_deals' => $job + ['value' => 1];
        }
        $quote = $deal->currentQuote;
        if ($metric && $quote?->status === 'given' && $quote->deal_id === $deal->id && ($metric === 'lost' || ! $quote->declined_at)) {
            yield $metric => $job + ['value' => $quote->amount_cents];
        }
    }

    /** @return \Generator<string, array|null> A null contribution flags missing financial evidence. */
    private function facts(Lead $lead, ReportFilters $filters): \Generator
    {
        $view = $filters->query['view'];
        $inquiry = ['id' => $lead->id, 'value' => 1, 'url' => '/leads/'.$lead->id];
        if ($view === 'pipeline') {
            $item = $inquiry + ['date' => $filters->now->toDateString(), 'reference' => $lead->stage];
            $restricted = $lead->contact?->do_not_contact_at;
            if ($restricted) {
                yield 'do_not_contact' => [
                    'id' => $lead->contact_id, 'value' => 1, 'url' => '/contacts/'.$lead->contact_id,
                    'name' => $lead->contact->name, 'date' => $restricted->toISOString(), 'reference' => 'Do not contact',
                ];
            }
            if ($lead->parked_at) {
                yield 'parked' => $item;

                return;
            }
            yield array_search($lead->stage, self::STAGES, true) => $item;
            yield 'active' => $item;
            yield from $this->opportunities($lead, $item['date']);

            return;
        }
        if ($view === 'entries') {
            $seen = [];
            foreach ($lead->events as $event) {
                if (! isset($seen[$event->type])) {
                    $seen[$event->type] = true;
                    $item = $inquiry + ['event_id' => $event->id, 'date' => $event->occurred_at->toISOString(), 'reference' => self::STAGES[$event->type]];
                    yield $event->type => $item;
                    yield 'entries' => $item;
                }
            }

            return;
        }

        $deal = $lead->deal;
        // A later close cannot contribute a sale, invoice or receipt at this cutoff.
        if ($deal?->closed_at?->gte($filters->until)) {
            return;
        }
        $invoice = $deal?->invoice;
        if (! $deal || $deal->billing_gap || ! $deal->closed_at || ! $deal->accepted_quote_id || ! $deal->contact ||
            ! $invoice || $invoice->contact_id !== $deal->contact_id || $invoice->quote_id !== $deal->accepted_quote_id ||
            $invoice->total_cents !== $deal->accepted_total_cents) {
            foreach (['won', 'booked', 'cash', 'receipts', 'outstanding', 'overdue', 'completed'] as $key) {
                yield $key => null;
            }

            return;
        }
        $job = ['url' => '/deals/'.$deal->id, 'deal_id' => $deal->id, 'reference' => $deal->name, 'name' => $invoice->customer_name];
        if ($filters->includes($deal->closed_at)) {
            $sale = $job + ['id' => $deal->id, 'date' => $deal->closed_at->toISOString()];
            yield 'won' => $sale + ['value' => 1];
            yield 'booked' => $sale + ['value' => $deal->accepted_total_cents];
        }
        if ($filters->includes($deal->completed_at)) {
            yield 'completed' => $job + ['id' => $lead->id, 'date' => $deal->completed_at->toISOString(), 'value' => 1];
        }

        try {
            $summary = InvoiceSummary::forInvoice($invoice, $filters->to);
        } catch (ValidationException) {
            // A damaged allocation cannot support a cash total. Retain the independent first-close facts.
            foreach (['cash', 'receipts', 'outstanding', 'overdue'] as $key) {
                yield $key => null;
            }

            return;
        }
        if (! $summary) {
            return;
        }
        if ($summary['allocation_review'] ?? false) {
            yield 'allocation_review' => null;
        }
        $link = '/invoices/'.$invoice->id;
        $base = ['invoice_id' => $invoice->id, 'number' => $invoice->number, 'name' => $invoice->customer_name];
        foreach ($summary['receipts'] as $receipt) {
            if ($receipt['received_on'] >= $filters->from) {
                $payment = $base + ['id' => $receipt['id'], 'reference' => $receipt['reference'], 'date' => $receipt['received_on'], 'url' => $link.'#receipt-'.$receipt['id']];
                yield 'cash' => $payment + ['value' => $receipt['amount_cents']];
                yield 'receipts' => $payment + ['value' => 1];
            }
        }
        foreach (['outstanding' => 'balance_cents', 'overdue' => 'overdue_cents'] as $measure => $field) {
            if ($summary[$field] > 0) {
                yield $measure => $base + ['id' => $invoice->id, 'reference' => $invoice->number, 'date' => $filters->to, 'url' => $link, 'value' => $summary[$field]];
            }
        }
    }
}
