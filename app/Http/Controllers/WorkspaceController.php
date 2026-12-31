<?php

namespace App\Http\Controllers;

use App\Models\Broker;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\LeadEvent;
use App\Models\Quote;
use App\Support\ActivityQueue;
use App\Support\BillingView;
use App\Support\BusinessClock;
use App\Support\CallHistory;
use App\Support\DealStages;
use App\Support\LeadQuery;
use App\Support\OutlookHistory;
use App\Support\Outreach;
use App\Support\QuoteView;
use App\Support\ReportFilters;
use App\Support\ReportQuery;
use App\Support\SalesOutreach;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends Controller
{
    private const SUMMARY = ['id', 'name', 'email', 'phone', 'stage', 'source', 'entered_at', 'parked_at', 'broker_id', 'service_id', 'owner_id'];

    private const RELATED = ['owner:id,name', 'broker:id,name,active', 'service:id,name,active'];

    public function home(Request $request, BusinessClock $clock, ReportQuery $reports): Response
    {
        $counts = [];
        foreach (['mine', 'week', 'parked'] as $view) {
            $counts[$view] = LeadQuery::forView($view, $request->user())->count();
        }

        $work = [];
        foreach (['today', 'tasks', 'overdue', 'cold', 'followups'] as $view) {
            $work[$view] = ActivityQueue::forUser($view, $request->user());
        }

        return Inertia::render('Home', [
            'management' => fn () => $request->user()->can('admin') ? $reports->run($request->user(), [
                'scope' => in_array($request->query('scope'), ReportFilters::SCOPES, true) ? $request->query('scope') : 'all',
            ], management: true) : null,
            'work' => $work,
            'counts' => $counts,
            'hour' => $clock->now()->hour,
            'recent' => Lead::select(self::SUMMARY)->with([...self::RELATED, 'deal:id,lead_id,service_id', 'deal.service:id,name'])
                ->when($request->query('recent') === 'broker', fn (Builder $recent) => $recent->where('source', 'broker'))
                ->withMax('events', 'occurred_at')->withMax('events', 'id')
                ->orderByDesc('events_max_occurred_at')->orderByDesc('events_max_id')
                ->latest('id')->limit(7)->get(),
        ]);
    }

    public function lead(Lead $lead): Response
    {
        return $this->record($lead);
    }

    public function deal(Deal $deal): Response
    {
        $deal->load(['service:id,name', 'currentQuote', 'draft', 'contact:id,name,email,phone,do_not_contact_at', 'converter:id,name']);
        abort_unless($deal->lead && $deal->contact, 404);

        $deal->setAttribute('billing', app(BillingView::class)->deal($deal));
        $deal->makeHidden(['signature', 'invoice']);

        return $this->record($deal->lead, $deal);
    }

    private function versions(Builder $query): Collection
    {
        return $query->with(['deal.service:id,name', 'deal.contact:id,name', 'deal.lead:id,name,stage,converted_at,parked_at', QuoteView::INVOICE, 'giver:id,name', 'rows'])
            ->latest('id')->get()->each(QuoteView::describe(...))->makeHidden('private_notes');
    }

    private function providerEvents(Lead|Contact $record): array
    {
        return [...CallHistory::forRecord($record), ...OutlookHistory::forRecord($record)];
    }

    private function attachOutreach(Lead $lead, Contact $contact): void
    {
        $lead->setRelation('contact', $contact);
        $lead->setAttribute('outreach', Outreach::for($lead));
        $lead->unsetRelation('contact');
    }

    /** @return array{contact:array,otherEvents:list<mixed>}|null */
    private function emailContext(Lead $lead, Collection $related): ?array
    {
        if (! $lead->contact) {
            return null;
        }

        $manualAndSimulated = LeadEvent::whereIn('lead_id', $related->modelKeys())->where('type', 'email')
            ->with('actor:id,name')->latest('occurred_at')->latest('id')->get();
        $otherMail = array_filter(OutlookHistory::forRecord($lead->contact),
            fn (array $event): bool => $event['lead_id'] !== $lead->id);

        return [
            'contact' => Outreach::for($lead->contact),
            'otherEvents' => [...$manualAndSimulated, ...$otherMail],
        ];
    }

    private function record(Lead $lead, ?Deal $deal = null): Response
    {
        $lead->load([
            ...self::RELATED,
            'creator:id,name', 'deal' => fn ($job) => $job->whereHas('contact')->whereHas('service')->select('id', 'name', 'lead_id', 'follow_up_status', 'follow_up_at'), 'nextTask.assignee:id,name',
            'tasks' => fn ($tasks) => $tasks->with(['assignee:id,name,active', 'previousTask.interaction', 'interaction', 'replacement'])->orderBy('due_at')->orderBy('id'),
            'interactions' => fn ($items) => $items->with(['participant:id,name', 'recorder:id,name'])->latest('occurred_at')->latest('id'),
            Outreach::CONTACT,
            'events' => fn ($events) => $events->with('actor:id,name')->latest('occurred_at')->latest('id'),
        ]);

        $lead->setAttribute('outreach', Outreach::for($lead));
        $related = $lead->contact
            ? $lead->contact->leads()->with([...self::RELATED, 'deal:id,name,lead_id,follow_up_status,follow_up_at'])
                ->whereKeyNot($lead->id)->latest('entered_at')->latest('id')
                ->get([...self::SUMMARY, 'contact_id', 'converted_at'])
                ->each(fn (Lead $other) => $this->attachOutreach($other, $lead->contact))
            : new Collection;

        if ($deal) {
            DealStages::present($deal);
        } elseif ($lead->deal) {
            $lead->deal->setRelation('invoice', app(BillingView::class)->invoices()
                ->where('deal_id', $lead->deal->id)->where('contact_id', $lead->contact_id)->first(['id', 'number']));
        }

        return Inertia::render('Leads/Show', [
            'hasPrivateIntake' => Gate::allows('admin') && $lead->getRawOriginal('private_intake') !== null,
            'deal' => $deal?->makeHidden('lead'),
            'providerEvents' => fn () => $this->providerEvents($lead),
            'quotes' => $lead->deal ? $this->versions(Quote::where('deal_id', $lead->deal->id)) : [],
            'lead' => $lead->makeHidden(['normalized_phone', 'normalized_email', 'is_demo']),
            'related' => $related,
            'emailContext' => fn () => $this->emailContext($lead, $related),
            'emailRestricted' => fn () => $lead->outreach['email'] && SalesOutreach::blockedRecipient($lead->outreach['email']),
        ]);
    }

    public function contact(Contact $contact, BillingView $billing): Response
    {
        $records = $contact->leads()->with([...self::RELATED, 'deal.currentQuote', 'deal.service:id,name', 'creator:id,name',
            'tasks' => fn ($tasks) => $tasks->where('kind', 'call')->where('state', 'open')->orderBy('due_at')->select('id', 'lead_id', 'kind', 'state', 'assignee_id', 'revision', 'due_at')])
            ->latest('entered_at')->latest('id')->get([...self::SUMMARY, 'version', 'converted_at', 'contact_id']);
        foreach ($records as $record) {
            $this->attachOutreach($record, $contact);
        }

        return Inertia::render('Related', [
            'outreach' => Outreach::for($contact),
            'emailRestricted' => fn () => $contact->email && SalesOutreach::blockedRecipient($contact->email),
            'providerEvents' => fn () => $this->providerEvents($contact),
            'contact' => $contact->load('owner:id,name')->makeHidden(['normalized_phone', 'normalized_email', 'is_demo']),
            'records' => $records,
            'invoices' => $billing->invoices()->with(BillingView::RELATIONS)->where('contact_id', $contact->id)
                ->latest('issued_on')->latest('id')->get()->map(fn (Invoice $item) => $billing->invoice($item))->filter()->values(),
            'events' => LeadEvent::whereIn('lead_id', $records->modelKeys())->with('actor:id,name')->latest('occurred_at')->latest('id')->get(),
            'quotes' => $this->versions(Quote::whereHas('deal', fn (Builder $q) => $q->where('contact_id', $contact->id)->whereIn('lead_id', $records->modelKeys()))),
        ]);
    }

    public function brokers(): Response
    {
        return Inertia::render('Brokers', [
            'directory' => Broker::select('id', 'name', 'active')
                ->withCount(['leads', 'leads as open_count' => fn (Builder $leads) => $leads
                    ->whereNull('converted_at')->whereNull('parked_at')])
                ->withMax('leads', 'entered_at')->orderBy('name')->get(),
        ]);
    }

    public function broker(Broker $broker): Response
    {
        return Inertia::render('Related', [
            'broker' => $broker->only(['id', 'name', 'active']),
            'records' => $broker->leads()->with(self::RELATED)->latest('entered_at')->latest('id')->get(self::SUMMARY),
        ]);
    }
}
