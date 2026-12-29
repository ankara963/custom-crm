<?php

namespace App\Http\Controllers;

use App\Models\Interaction;
use App\Models\Lead;
use App\Models\LiveCall;
use App\Models\Task;
use App\Models\User;
use App\Support\ActivityQueue;
use App\Support\Outreach;
use Illuminate\Database\Eloquent\Builder;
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
        $relations = [Outreach::CONTACT, 'deal:id,lead_id,follow_up_status,follow_up_at', 'owner:id,name', 'service:id,name'];
        if ($cold) {
            $query->with([...$relations, 'nextTask:id,lead_id,subject,due_at'])->orderBy('entered_at', $sort);
        } else {
            $query->with(['lead' => $relations, 'assignee:id,name', 'previousTask.interaction.participant:id,name', 'previousTask.interaction.recorder:id,name'])
                ->orderBy('due_at', $sort);
        }
        $items = $query->orderBy('id')->forPage($page, 12)->get();
        $previous = $cold ? collect() : Interaction::whereIn('lead_id', $items->pluck('lead_id'))
            ->where('kind', 'call')->with(['participant:id,name', 'recorder:id,name'])->latest('occurred_at')->latest('id')
            ->get()->unique('lead_id')->keyBy('lead_id');

        $attempts = LiveCall::current()->whereIn('lead_id', $items->pluck($cold ? 'id' : 'lead_id'))
            ->where(fn (Builder $calls) => $calls->whereNull('contact_id')
                ->orWhereIn('lead_id', Lead::select('id')->whereColumn('leads.contact_id', 'live_calls.contact_id')));
        $latest = $attempts->whereNotNull('ended_at')->selectRaw('MAX(id)')->groupBy('lead_id');
        $history = LiveCall::whereIn('id', $latest)->get()->keyBy('lead_id');
        $active = LiveCall::activeFor($cold ? $items : $items->pluck('lead'), $request->user()->id)
            ->addSelect(['linked_contact' => Lead::select('contact_id')->whereColumn('leads.id', 'live_calls.lead_id')])
            ->get()->keyBy('lead_id');
        $onCall = $active->map(fn (LiveCall $call) => $call->contact_id ?? $call->linked_contact)->filter()->flip();

        $rows = $items->map(function (Lead|Task $item) use ($queue, $previous, $history, $active, $onCall): array {
            $task = $item instanceof Task ? $item : null;
            $lead = $task ? $task->lead : $item;
            $outreach = Outreach::for($lead);
            $prior = $task?->previousTask?->interaction ?? $previous->get($lead->id);
            $live = $history->get($lead->id);
            $current = $active->get($lead->id);
            $differentContact = $current?->contact_id && $current->contact_id !== $lead->contact_id;
            if ($live && (! $prior || $live->callback_task_id === $task?->id || $live->started_at->gte($prior->occurred_at))) {
                $rep = ['id' => $live->actor_id, 'name' => $live->caller];
                $prior = [
                    'origin' => 'dialer', 'outcome' => LiveCall::OUTCOMES[$live->state], 'occurred_at' => $live->started_at,
                    'participant' => $rep, 'recorder' => $rep, 'summary' => $live->notes,
                ];
            }

            return [
                'id' => $item->id,
                'lead' => $lead->only(['id', 'owner_id', 'owner', 'stage', 'service', 'entered_at']) + [
                    'name' => $outreach['name'] ?? $lead->name,
                    'phone' => $outreach['phone'], 'email' => $outreach['email'], 'outreach' => $outreach,
                    'next_task' => $task ? null : $lead->nextTask,
                ],
                'task' => $task?->only(['id', 'kind', 'sales_follow_up', 'subject', 'revision', 'assignee_id', 'assignee', 'due_at', 'state']),
                'period' => $task ? $queue->period($task) : null,
                'previous' => $prior,
                'active_elsewhere' => $differentContact || (! $current && $lead->contact_id && $onCall->has($lead->contact_id)),
                'live_call' => ($differentContact ? $live : ($current ?? $live))?->summary(),
            ];
        });

        return Inertia::render('Activities', [
            'activeCall' => $active->firstWhere('actor_id', $request->user()->id)?->summary(),
            'rows' => $rows, 'total' => $total, 'lastPage' => $lastPage,
            'filters' => compact('view', 'staff', 'due', 'page', 'sort'),
            'views' => array_intersect_key(ActivityQueue::VIEWS, array_flip($views)),
            'periods' => ActivityQueue::PERIODS,
        ]);
    }
}
