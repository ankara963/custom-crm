<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class ReportFilters
{
    public const SCOPES = ['all', 'walkthrough', 'exclude_qa'];

    public const VIEWS = [
        'broker' => 'Sales by broker', 'service' => 'Sales by service',
        'collections' => 'Collections', 'pipeline' => 'Pipeline', 'entries' => 'Stage entries',
    ];

    public CarbonImmutable $start;

    public CarbonImmutable $until;

    public string $from;

    public string $to;

    public function __construct(public CarbonImmutable $now, public array $query)
    {
        $today = $now->startOfDay();
        $start = match ($query['range']) {
            'custom' => CarbonImmutable::parse($query['from'], $now->timezone),
            'today' => $today,
            'week' => $today->startOfWeek(CarbonImmutable::MONDAY),
            default => $today->startOfMonth(),
        };
        $end = $query['range'] === 'custom' ? CarbonImmutable::parse($query['to'], $now->timezone) : $today;
        $this->from = $start->toDateString();
        $this->to = $end->toDateString();
        $this->start = $start->utc();
        $this->until = $end->addDay()->utc();
    }

    public static function parse(array $input, CarbonImmutable $now): self
    {
        $input += ['view' => 'broker', 'scope' => 'all', 'range' => 'month'];
        $data = Validator::make($input, [
            'view' => ['required', 'string', Rule::in(array_keys(self::VIEWS))],
            'scope' => ['required', 'string', Rule::in(self::SCOPES)],
            'range' => ['required', 'string', 'in:today,week,month,custom'],
            'from' => ['bail', 'required_if:range,custom', 'prohibited_unless:range,custom', 'date_format:Y-m-d', 'before_or_equal:'.$now->toDateString()],
            'to' => ['bail', 'required_if:range,custom', 'prohibited_unless:range,custom', 'date_format:Y-m-d', 'before_or_equal:'.$now->toDateString(), 'after_or_equal:from'],
            'service' => ['sometimes', 'integer', 'min:1'],
            'source' => ['sometimes', 'string', 'regex:/^(direct|unknown|[1-9]\d*)$/D'],
            'metric' => ['sometimes', 'string', 'max:24'],
            'group' => ['sometimes', 'required_with:metric', 'string', 'regex:/^(direct|unknown|unassigned|[1-9]\d*)$/D'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'summary_page' => ['exclude_without:metric', 'integer', 'min:1'],
        ], [
            'from.required_if' => 'Choose a start date.',
            'to.required_if' => 'Choose an end date.',
            '*.date_format' => 'Use a valid calendar date in YYYY-MM-DD format.',
            '*.before_or_equal' => 'Choose a date on or before '.$now->toDateString().'.',
            'to.after_or_equal' => 'The end date must be on or after the start date.',
        ])->validate();
        if (isset($data['group']) && ! isset($data['metric'])) {
            throw ValidationException::withMessages(['group' => 'Select a measure before choosing its group.']);
        }

        return new self($now, $data);
    }

    public function includes(?CarbonImmutable $instant): bool
    {
        return $instant && $instant->gte($this->start) && $instant->lt($this->until);
    }

    public function workload(): bool
    {
        return in_array($this->query['view'], ['pipeline', 'entries'], true);
    }

    /** @return array{from:string,to:string,today:string,timezone:string} */
    public function period(): array
    {
        return ['from' => $this->from, 'to' => $this->to, 'today' => $this->now->toDateString(), 'timezone' => $this->now->timezoneName];
    }
}
