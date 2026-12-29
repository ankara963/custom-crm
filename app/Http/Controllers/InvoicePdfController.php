<?php

namespace App\Http\Controllers;

use App\Models\DemoState;
use App\Support\BillingView;
use App\Support\InvoicePdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

class InvoicePdfController extends Controller
{
    public function __invoke(Request $request, int $invoice, BillingView $billing, InvoicePdf $renderer): Response
    {
        abort_unless($request->query('generation') === DemoState::sole()->generation, 404);
        $record = $billing->invoices()->findOrFail($invoice);
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        try {
            $data = $billing->invoice($record, true);
            $bytes = $renderer->render($data);
        } catch (Throwable $exception) {
            report($exception);

            return response('The sample invoice PDF is unavailable. Check the local browser installation and retry the download.', 503, $headers + [
                'Content-Type' => 'text/plain; charset=UTF-8', 'Retry-After' => '3',
            ]);
        }

        return response($bytes, 200, $headers + [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$record->number.'.pdf"',
        ]);
    }
}
