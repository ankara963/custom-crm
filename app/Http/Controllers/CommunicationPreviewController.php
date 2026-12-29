<?php

namespace App\Http\Controllers;

use App\Http\Requests\PreviewRequest;
use App\Models\Lead;
use App\Support\ActionReceipt;
use App\Support\CommunicationPreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommunicationPreviewController extends Controller
{
    public function show(Request $request, Lead $lead, CommunicationPreview $preview): JsonResponse
    {
        return response()->json($preview->context($lead, $request->user()))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(PreviewRequest $request, Lead $lead, string $operation, CommunicationPreview $preview): JsonResponse
    {
        $result = ActionReceipt::run($request, "preview:{$lead->id}:{$operation}", function () use ($request, $lead, $operation, $preview): array {
            $locked = Lead::lockForUpdate()->findOrFail($lead->id);

            return $preview->perform($locked, $request->user(), $operation, $request->validated());
        });

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }
}
