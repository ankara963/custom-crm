<?php

namespace App\Http\Controllers;

use App\Http\Requests\LiveCallRequest;
use App\Models\Lead;
use App\Models\LiveCall;
use App\Support\LiveCalls;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class LiveCallController extends Controller
{
    public function __construct(private readonly LiveCalls $calls) {}

    public function start(LiveCallRequest $request, Lead $lead): JsonResponse
    {
        return $this->response($this->calls->start($request, $lead));
    }

    public function show(Request $request, int $call): JsonResponse
    {
        $record = LiveCall::current()->where('actor_id', $request->user()->id)->findOrFail($call);

        return $this->response($record);
    }

    public function end(LiveCallRequest $request, int $call): JsonResponse
    {
        return $this->response($this->calls->end($request, $call));
    }

    public function followUp(LiveCallRequest $request, int $call): JsonResponse
    {
        return $this->response($this->calls->followUp($request, $call));
    }

    public function webhook(Request $request): Response
    {
        $this->calls->webhook($request);

        return response()->noContent();
    }

    private function response(LiveCall $call): JsonResponse
    {
        return response()->json(['call' => $call->summary() + ['can_schedule' => $this->calls->canSchedule($call)]])->header('Cache-Control', 'private, no-store');
    }
}
