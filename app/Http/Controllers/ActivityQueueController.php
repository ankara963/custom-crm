<?php

namespace App\Http\Controllers;

use App\Models\Interaction;
use App\Models\Lead;
use App\Models\Task;
use App\Models\User;
use App\Support\ActivityQueue;
use App\Support\Outreach;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActivityQueueController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $views = $request->routeIs('calls.index') ? ['followups', 'cold'] : ['tasks', 'overdue'];
        $view = in_array($request->query('view'), $views, true) ? $request->query('view') : $views[0];
        $staff = match (true) {
            $request->query('staff') === 'all' => null,
            User::whereNotNull('demo_account')->whereKey($request->integer('staff'))->exists() => $request->integer('staff'),
            default => $request->user()->id,
        };
        $due = match ($view) {
            'cold' => 'all',
            'overdue' => 'overdue',
            default => in_array($request->query('due'), array_keys(ActivityQueue::PERIODS), true) ? $request->query('due') : 'all',
        };
        $queue = new ActivityQueue($view, $staff, $due);
        $query = $queue->query();
        $total = $query->count();
        $lastPage = max(1, (int) ceil($total / 12));
        $page = max(1, min($request->integer('page', 1), $lastPage));
        $sort = $request->query('sort') === 'desc' ? 'desc' : 'asc';
        $cold = $view === 'cold';
        $relations = [Outreach::CONTACT, 'owner:id,name', 'service:id,name'];
        if ($cold) {
            $query->with($relations)->orderBy('entered_at', $sort);
        } else {
            $query->with(['lead' => $relations, 'assignee:id,name', 'previousTask.interaction.participant:id,name', 'previousTask.interaction.recorder:id,name'])
                ->orderBy('due_at', $sort);
        }
        $items = $query->orderBy('id')->forPage($page, 12)->get();
        $previous = $cold ? collect() : Interaction::whereIn('lead_id', $items->pluck('lead_id'))
            ->where('kind', 'call')->with(['participant:id,name', 'recorder:id,name'])->latest('occurred_at')->latest('id')
            ->get()->unique('lead_id')->keyBy('lead_id');

        $rows = $items->map(function (Lead|Task $item) use ($queue, $previous): array {
            $task = $item instanceof Task ? $item : null;
            $lead = $task ? $task->lead : $item;
            $outreach = Outreach::for($lead);

            return [
                'id' => $item->id,
                'lead' => $lead->only(['id', 'owner_id', 'owner', 'stage', 'service', 'entered_at']) + [
                    'name' => $outreach['name'] ?? $lead->name,
                    'phone' => $outreach['phone'], 'email' => $outreach['email'], 'outreach' => $outreach,
                ],
                'task' => $task?->only(['id', 'kind', 'subject', 'revision', 'assignee_id', 'assignee', 'due_at', 'state']),
                'period' => $task ? $queue->period($task) : null,
                'previous' => $task?->previousTask?->interaction ?? $previous->get($lead->id),
            ];
        });

        return Inertia::render('Activities', [
            'rows' => $rows, 'total' => $total, 'lastPage' => $lastPage,
            'filters' => compact('view', 'staff', 'due', 'page', 'sort'),
            'views' => array_intersect_key(ActivityQueue::VIEWS, array_flip($views)),
            'periods' => ActivityQueue::PERIODS,
        ]);
    }
}
