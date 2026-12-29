<?php

namespace App\Http\Controllers;

use App\Http\Requests\BillingRequest;
use App\Models\Deal;
use App\Support\BillingWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class BillingController extends Controller
{
    public function __invoke(BillingRequest $request, Deal $deal, BillingWorkflow $billing): RedirectResponse|JsonResponse
    {
        $result = $billing->record($request, $deal);
        if ($request->expectsJson()) {
            return response()->json($result);
        }
        $success = match ($request->route()->getName()) {
            'billing.receipts' => 'Sample payment recorded.',
            'billing.signature' => 'Signed agreement confirmed.',
            'billing.complete' => 'Work completed. Any outstanding balance remains due.',
        };

        return back()->with('success', $success)->with('invoice_id', $result['invoice_id']);
    }
}
