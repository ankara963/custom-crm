<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\LiveCall;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class ActivityQueue
{
    public const VIEWS = [
        'cold' => 'Cold calls',
        'followups' => 'Follow-ups',
        'tasks' => 'Tasks',
        'overdue' => 'Overdue calls and tasks',
    ];

    public const PERIODS = ['all' => 'All dates', 'overdue' => 'Overdue', 'today' => 'Today', 'future' => 'Future'];

    private readonly CarbonImmutable $today;

    private readonly CarbonImmutable $tomorrow;

    public function __construct(
        public readonly string $view,
        public readonly ?int $staff,
        public readonly string $due = 'all',
    ) {
        $start = app(BusinessClock::class)->now()->startOfDay();
        $this->today = $start->utc();
        $this->tomorrow = $start->addDay()->utc();
    }

    public static function forUser(string $view, User $user): array
    {
        $queue = match ($view) {
            'today' => new self('followups', $user->id, 'today'),
            'overdue' => new self('overdue', $user->id, 'overdue'),
            default => new self($view, $user->id),
        };

        return ['count' => $queue->query()->count(), 'url' => $queue->url()];
    }

    public function url(): string
    {
        $route = in_array($this->view, ['cold', 'followups'], true) ? 'calls.index' : 'tasks.index';

        return route($route, ['view' => $this->view, 'staff' => $this->staff ?? 'all', 'due' => $this->due], false);
    }

    /** @return Builder<Lead> */
    public static function coldCalls(): Builder
    {
        return Lead::query()->whereNull('converted_at')->whereNull('parked_at')->where(Outreach::withPhone(...))
            ->where(SalesOutreach::allowed(...))
            ->whereNotIn('leads.id', LiveCall::current()->select('lead_id')->whereNotNull('ended_at'))
            ->whereDoesntHave('interactions', fn (Builder $query) => $query->where('kind', 'call'))
            ->whereDoesntHave('tasks', fn (Builder $query) => $query->where('kind', 'call')->where('state', 'open'));
    }

    /** @return Builder<Task>|Builder<Lead> */
    public function query(): Builder
    {
        if ($this->view === 'cold') {
            return self::coldCalls()->when($this->staff, fn (Builder $query, int $id) => $query->where('owner_id', $id));
        }

        $query = Task::query()->where('state', 'open')
            ->whereHas('lead', fn (Builder $leads) => $leads->whereNull('parked_at'))
            ->where(fn (Builder $tasks) => $tasks->where('kind', '!=', 'call')
                ->orWhereHas('lead', fn (Builder $leads) => $leads->where(Outreach::withPhone(...))))
            ->when($this->staff, fn (Builder $query, int $id) => $query->where('assignee_id', $id));
        $internal = fn (Builder $tasks) => $tasks->where('kind', 'task')->where('sales_follow_up', false);
        if ($this->view === 'followups') {
            $query->where(fn (Builder $tasks) => $tasks->where('kind', 'call')->orWhere('sales_follow_up', true))
                ->whereHas('lead', SalesOutreach::allowed(...));
        } elseif ($this->view === 'overdue') {
            $query->where(fn (Builder $tasks) => $tasks->where($internal)->orWhereHas('lead', SalesOutreach::allowed(...)));
        } else {
            $query->where($internal);
        }

        return match ($this->due) {
            'overdue' => $query->where('due_at', '<', $this->today),
            'today' => $query->where('due_at', '>=', $this->today)->where('due_at', '<', $this->tomorrow),
            'future' => $query->where('due_at', '>=', $this->tomorrow),
            default => $query,
        };
    }

    public function period(Task $task): string
    {
        return match (true) {
            $task->due_at->lt($this->today) => 'overdue',
            $task->due_at->lt($this->tomorrow) => 'today',
            default => 'future',
        };
    }
}
