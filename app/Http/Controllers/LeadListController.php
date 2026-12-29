<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\PersonalView;
use App\Support\LeadQuery;
use App\Support\Outreach;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LeadListController extends Controller
{
    public function index(Request $request): Response
    {
        $views = PersonalView::where('user_id', $request->user()->id)
            ->where('module', 'leads')->orderBy('name')->get();
        $savedId = filter_var($request->query('saved'), FILTER_VALIDATE_INT);
        $saved = $savedId ? $views->find($savedId) : null;
        $state = $this->criteria($request, $saved);

        $query = LeadQuery::filtered($state['filters'], $request->user());
        $total = $query->count();
        $lastPage = max(1, (int) ceil($total / $state['per_page']));
        $page = min($lastPage, $state['page']);

        $rows = $query->with([Outreach::CONTACT, 'deal:id,lead_id,follow_up_status,follow_up_at', 'owner:id,name', 'creator:id,name', 'service:id,name', 'broker:id,name'])
            ->when($state['sort'] === 'next_action_date', fn ($q) => $q->orderByRaw('next_action_date is null'))
            ->orderBy($state['sort'], $state['direction'])
            ->orderBy('id', $state['direction'])
            ->forPage($page, $state['per_page'])
            ->get()
            ->map(fn (Lead $lead) => [
                ...$lead->only(['id', 'name', 'source', 'stage', 'next_action']),
                ...Arr::only(Outreach::for($lead), ['email', 'phone', 'do_not_contact']),
                'contact_id' => $lead->contact_id, 'deal_id' => $lead->deal?->id,
                'parked' => $lead->parked_at !== null,
                'next_action_date' => $lead->next_action_date?->toDateString(),
                'entered_at' => $lead->entered_at->toIso8601String(),
                'creator' => $lead->creator->name,
                'owner' => $lead->owner->name,
                'service' => $lead->service?->name,
                'broker' => $lead->broker?->name,
            ]);

        return Inertia::render('Leads/Index', [
            'leads' => $rows,
            'total' => $total,
            'hasConverted' => ! $total && $state['filters']['view'] === 'open' && Lead::whereNotNull('converted_at')->exists(),
            'hasLeads' => $total > 0 || Lead::query()->exists(),
            'lastPage' => $lastPage,
            'criteria' => [...$state, 'page' => $page, 'saved' => $saved?->id],
            'normalized' => $state['normalized'] || $page !== $state['page'] || ($request->has('saved') && ! $saved),
            'savedViews' => $views->map->only(['id', 'name']),
            'views' => LeadQuery::VIEWS,
            'columnLabels' => LeadQuery::COLUMNS,
            'defaultColumns' => LeadQuery::DEFAULT_COLUMNS,
            'sizes' => LeadQuery::SIZES,
        ]);
    }

    /**
     * A saved view supplies defaults. An explicit base view represents a complete
     * URL filter set, so clearing a filter never silently reapplies a saved one.
     *
     * @return array{filters:array,columns:array,sort:string,direction:string,page:int,per_page:int,normalized:bool}
     */
    private function criteria(Request $request, ?PersonalView $saved): array
    {
        $filterRules = LeadQuery::filterRules();
        $defaults = [
            'view' => 'open',
            'sort' => 'entered_at',
            'direction' => 'desc',
            'page' => 1,
            'per_page' => LeadQuery::SIZES[0],
        ];
        $savedFilters = $request->has('view') ? [] : ($saved?->filters ?? []);
        $invalidFilters = ! is_array($savedFilters);
        if ($invalidFilters) {
            $savedFilters = [];
        }
        $columns = $request->has('columns')
            ? explode(',', is_string($request->query('columns')) ? $request->query('columns') : '')
            : ($saved?->columns ?? LeadQuery::DEFAULT_COLUMNS);
        $columns = is_array($columns) ? $columns : [];
        $allowed = array_filter($columns, fn ($key) => is_string($key) && isset(LeadQuery::COLUMNS[$key]));
        $visible = array_values(array_unique(['name', ...array_values($allowed)]));
        $rules = [
            ...$filterRules,
            'sort' => ['string', Rule::in(LeadQuery::SORTS)],
            'direction' => ['string', Rule::in(['asc', 'desc'])],
            'page' => ['integer', 'min:1'],
            'per_page' => ['integer', Rule::in(LeadQuery::SIZES)],
        ];
        $raw = array_replace($defaults, Arr::only($savedFilters, array_keys($filterRules)), [
            'sort' => $saved?->sort ?? $defaults['sort'],
            'direction' => $saved?->direction ?? $defaults['direction'],
        ], Arr::only($request->query(), array_keys($rules)));

        $invalid = Validator::make($raw, $rules)->errors()->keys();
        $safe = array_replace($defaults, Arr::except($raw, $invalid));

        return [
            'filters' => array_filter(Arr::only($safe, array_keys($filterRules)), fn ($value) => $value !== null),
            'columns' => $visible,
            'sort' => $safe['sort'],
            'direction' => $safe['direction'],
            'page' => (int) $safe['page'],
            'per_page' => (int) $safe['per_page'],
            'normalized' => $invalidFilters || $invalid !== [] || $visible !== $columns || array_diff_key($savedFilters, $filterRules) !== [],
        ];
    }
}
