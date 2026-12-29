<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

final class LeadQuery
{
    public const VIEWS = [
        'open' => 'All Open Leads',
        'mine' => 'My Open Leads',
        'week' => 'New This Week',
        'parked' => 'Parked',
        'converted' => 'Converted Leads',
        'all' => 'All Leads',
    ];

    public const COLUMNS = [
        'name' => 'Lead name',
        'contact' => 'Preferred contact',
        'interest' => 'Interest',
        'referrer' => 'Referred by',
        'owner' => 'Owner',
        'next' => 'Next action',
        'created' => 'Created',
        'creator' => 'Entered by',
        'stage' => 'Stage',
    ];

    public const DEFAULT_COLUMNS = ['name', 'contact', 'interest', 'referrer', 'owner', 'next', 'created'];

    public const SORTS = ['entered_at', 'name', 'next_action_date'];

    public const SIZES = [10, 20, 50];

    /** @return array<string, array<mixed>> */
    public static function filterRules(): array
    {
        return [
            'view' => ['required', 'string', Rule::in(array_keys(self::VIEWS))],
            'q' => ['nullable', 'string', 'max:120'],
            'owner' => ['nullable', 'integer', Rule::exists('users', 'id')->whereNotNull('demo_account')],
            'source' => ['nullable', 'string', Rule::in(['broker', 'direct', 'unknown'])],
            'broker' => ['nullable', 'integer', Rule::exists('brokers', 'id')->where('is_demo', true)],
            'service' => ['nullable', 'integer', Rule::exists('services', 'id')->where('is_demo', true)],
            'action' => ['nullable', 'string', Rule::in(['today', 'overdue', 'none'])],
        ];
    }

    /** @return Builder<Lead> */
    public static function forView(string $view, User $user): Builder
    {
        $leads = Lead::query();

        if ($view === 'week') {
            $monday = app(BusinessClock::class)->now()->startOfWeek(CarbonImmutable::MONDAY);

            return $leads->where('entered_at', '>=', $monday->utc())
                ->where('entered_at', '<', $monday->addWeek()->utc());
        }

        if ($view === 'parked') {
            return $leads->whereNotNull('parked_at');
        }

        if ($view === 'converted') {
            return $leads->whereNotNull('converted_at');
        }
        if ($view === 'all') {
            return $leads;
        }

        return $leads->whereNull('converted_at')->whereNull('parked_at')
            ->when($view === 'mine', fn (Builder $query) => $query->where('owner_id', $user->id));
    }

    /**
     * @param  array{view:string, q?:string, owner?:int, service?:int, broker?:int, source?:string, action?:string}  $filters
     * @return Builder<Lead>
     */
    public static function filtered(array $filters, User $user): Builder
    {
        $query = self::forView($filters['view'], $user);

        foreach (['owner' => 'owner_id', 'service' => 'service_id', 'broker' => 'broker_id', 'source' => 'source'] as $filter => $column) {
            if (isset($filters[$filter])) {
                $query->where($column, $filters[$filter]);
            }
        }

        if (isset($filters['action'])) {
            $today = app(BusinessClock::class)->now()->toDateString();
            match ($filters['action']) {
                'today' => $query->whereNull('parked_at')->where('next_action_date', $today),
                'overdue' => $query->whereNull('parked_at')->where('next_action_date', '<', $today),
                'none' => $query->whereNull('next_action'),
            };
        }

        if (isset($filters['q'])) {
            $search = $filters['q'];
            $identity = static function (Builder $match) use ($search): void {
                $term = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $match->whereRaw("lower(name) like ? escape '!'", [$term])
                    ->orWhereRaw("normalized_email like ? escape '!'", [$term]);

                if (preg_match('/^[+()\d.\s-]+$/', $search) && ($digits = ContactKeys::phone($search)) !== null) {
                    $match->orWhere('normalized_phone', 'like', '%'.$digits.'%');
                }
            };
            $query->where(fn (Builder $match) => $match->where($identity)
                ->orWhereHas('contact', fn (Builder $contact) => $contact->where($identity)));
        }

        return $query;
    }
}
