<?php

namespace App\Http\Controllers;

use App\Http\Requests\ActivityRequest;
use App\Models\Lead;
use App\Support\ActionReceipt;
use App\Support\ActivityWriter;
use App\Support\BusinessClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class ActivityController extends Controller
{
    public function __construct(private BusinessClock $clock) {}

    public function schedule(ActivityRequest $request, Lead $lead): RedirectResponse|JsonResponse
    {
        return $this->perform($request, $lead, 'schedule');
    }

    public function change(ActivityRequest $request, Lead $lead, int $task, string $action): RedirectResponse|JsonResponse
    {
        return $this->perform($request, $lead, $action, $task);
    }

    public function log(ActivityRequest $request, Lead $lead): RedirectResponse|JsonResponse
    {
        return $this->perform($request, $lead, 'log', $request->validated('task_id'));
    }

    private function perform(ActivityRequest $request, Lead $lead, string $action, ?int $task = null): RedirectResponse|JsonResponse
    {
        // Logging takes its task ID from the body, so changing it must invalidate a retry.
        $operation = "activity:{$lead->id}:{$action}".($action === 'log' ? '' : ":{$task}");
        $result = ActionReceipt::run($request, $operation, function () use ($request, $lead, $action, $task): array {
            $locked = Lead::query()->lockForUpdate()->findOrFail($lead->id);
            $writer = new ActivityWriter($locked, $request->user(), $request->input('request_key'), $this->clock->now());

            return $writer->execute($action, $request->validated(), $task);
        });

        return $request->expectsJson()
            ? response()->json($result)
            : back()->with('success', $action === 'log' ? 'Activity recorded.' : 'Task saved.')->with('activity', $result);
    }
}
