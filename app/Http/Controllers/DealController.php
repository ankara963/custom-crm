<?php

namespace App\Http\Controllers;

use App\Models\Deal;
use App\Models\Lead;
use App\Support\ActionReceipt;
use App\Support\BillingView;
use App\Support\DealStages;
use App\Support\LeadQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DealController extends Controller
{
    public function index(Request $request, BillingView $billing): Response|RedirectResponse
    {
        $layout = $request->query('layout') === 'list' ? 'list' : 'kanban';
        $view = in_array($request->query('view'), ['progress', 'review', 'parked', 'closed', 'completed'], true) ? $request->query('view') : 'all';
        $owner = $request->integer('owner', strict: true);
        $service = $request->integer('service', strict: true);
        $q = Str::lower(Str::limit(trim($request->string('q', '', true)->value()), 120, ''));

        $query = Deal::query()->whereHas('contact')->whereHas('service')
            ->whereHas('lead', function (Builder $leads) use ($view, $owner): void {
                $leads->whereNotNull('converted_at')
                    ->when($owner, fn (Builder $filter) => $filter->where('owner_id', $owner));
                if (in_array($view, ['closed', 'completed'], true)) {
                    $leads->where('stage', ucfirst($view));
                } elseif ($view === 'progress') {
                    $leads->where('stage', '!=', 'Completed');
                } elseif ($view === 'review') {
                    $leads->where('stage', 'Pending')->whereDoesntHave('nextTask');
                }
                $view === 'parked' ? $leads->whereNotNull('parked_at') : $leads->whereNull('parked_at');
            })
            ->when($service, fn (Builder $query) => $query->where('deals.service_id', $service))
            ->when($q !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereRaw('instr(lower(deals.name), ?) > 0', [$q])
                ->orWhereHas('contact', fn (Builder $contacts) => $contacts->whereRaw('instr(lower(contacts.name), ?) > 0', [$q]))));

        $totals = [];
        foreach (DealStages::ALL as $stage) {
            $totals[$stage] = ['count' => 0, 'amount_cents' => 0];
        }

        // Group before pagination, joining only the single current given version.
        $groups = (clone $query)
            ->join('leads', 'leads.id', '=', 'deals.lead_id')
            ->leftJoin('quotes', fn ($join) => $join->on('quotes.id', '=', 'deals.current_quote_id')
                ->on('quotes.deal_id', '=', 'deals.id')->where('quotes.status', 'given')->where('quotes.is_demo', true))
            ->selectRaw('leads.stage, count(*) as total, coalesce(sum(quotes.amount_cents), 0) as cents')
            ->groupBy('leads.stage')->get();
        foreach ($groups as $group) {
            $totals[$group->stage] = ['count' => (int) $group->total, 'amount_cents' => (int) $group->cents];
        }

        $total = array_sum(array_column($totals, 'count'));
        if ($view === 'parked' && ! $total) {
            return to_route('leads.index', ['view' => 'parked']);
        }
        $pages = $layout === 'list' ? max(1, (int) ceil($total / 20)) : 1;
        $page = min($pages, max(1, $request->integer('page', 1, true)));
        $records = $query->with([
            'contact:id,name', 'service:id,name', 'lead:id,owner_id,stage,parked_at,converted_at,version',
            'lead.events' => fn ($events) => $events->select('id', 'lead_id', 'type', 'changes')
                ->where('type', 'call')->latest('occurred_at')->latest('id')->limit(1),
            'lead.owner:id,name', 'lead.nextTask:id,lead_id,subject,due_at',
            'currentQuote' => fn ($quote) => $quote->select('id', 'deal_id', 'amount_cents', 'version', 'status', 'given_at')->where('status', 'given'),
            'currentQuote.rows', 'signature', 'invoice.dues', 'invoice.receipts.actor', 'invoice.receipts.allocations',
            'draft:id,deal_id',
        ])->latest('converted_at')->latest('id')
            ->when($layout === 'list', fn (Builder $rows) => $rows->forPage($page, 20))
            ->get(['id', 'name', 'lead_id', 'contact_id', 'service_id', 'current_quote_id', 'accepted_quote_id', 'closed_at', 'close_cause', 'completed_at', 'billing_gap']);
        foreach ($records as $deal) {
            $deal->setAttribute('billing', $billing->deal($deal));
            DealStages::present($deal);
            $deal->lead->unsetRelation('events');
            $deal->makeHidden(['invoice', 'signature']);
            $deal->currentQuote?->makeHidden('rows');
        }

        return Inertia::render('Deals', [
            'openLeads' => LeadQuery::forView('open', $request->user())->count(),
            'deals' => $records, 'totals' => $totals, 'total' => $total, 'pages' => $pages,
            'filters' => compact('layout', 'view', 'owner', 'service', 'q', 'page'),
        ]);
    }

    public function move(Request $request, Deal $deal): RedirectResponse
    {
        $data = $request->validate([
            'stage' => ['required', Rule::in(DealStages::ALL)], 'version' => ['required', 'integer', 'min:1'],
        ]);
        ActionReceipt::run($request, "move:{$deal->id}", function () use ($deal, $data): array {
            $lead = Lead::lockForUpdate()->findOrFail($deal->lead_id);
            if ($lead->version !== (int) $data['version']) {
                throw ValidationException::withMessages(['version' => 'This deal changed. Reload before moving it.']);
            }
            DealStages::assertCanRequest($lead, $data['stage']);

            return ['deal_id' => $deal->id];
        });

        $return = $request->input('return_to');
        $query = is_string($return) && preg_match('~^/deals(?:\?[^#\r\n]*)?$~D', $return)
            ? '?'.http_build_query(['return_to' => $return]) : '';

        return redirect('/deals/'.$deal->id.'/quote'.$query);
    }
}
