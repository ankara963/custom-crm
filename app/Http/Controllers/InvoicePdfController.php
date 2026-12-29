<?php

namespace App\Http\Controllers;

use App\Models\ClientFileEvent;
use App\Models\DemoState;
use App\Models\SampleFile;
use App\Support\BillingView;
use App\Support\InvoicePdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

class InvoicePdfController extends Controller
{
    public function __invoke(Request $request, int $invoice, BillingView $billing, InvoicePdf $renderer): Response|JsonResponse
    {
        abort_unless($request->query('generation') === DemoState::sole()->generation, 404);
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        $stage = 'invoice_preparation';
        try {
            $record = $billing->invoices()->find($invoice);
            if (! $record) {
                return response('', 404, $headers);
            }
            $data = $billing->invoice($record, true);
            if ($data === null) {
                return response('', 404, $headers);
            }
            $stage = 'pdf_render';
            $bytes = $renderer->render($data);
            if (! InvoicePdf::isComplete($bytes)) {
                throw new \RuntimeException('Incomplete invoice PDF.');
            }

            if ($request->isMethod('get')) {
                $stage = 'file_history';
                $file = SampleFile::where('invoice_id', $record->id)->where('source', 'generated')
                    ->where('contact_id', $record->contact_id)->where('deal_id', $record->deal_id)->first();
                if ($file) {
                    ClientFileEvent::record($file, $request->user(), 'Downloaded');
                }
            }
        } catch (Throwable) {
            $reference = 'PDF-'.strtoupper(bin2hex(random_bytes(6)));
            Log::error('Invoice PDF failed', [
                'reference' => $reference,
                'stage' => $stage,
            ]);
            $headers['Retry-After'] = '3';
            $message = 'We couldn’t create the PDF. Please retry or share the reference with support.';

            return $request->expectsJson()
                ? response()->json(compact('message', 'reference'), 503, $headers)
                : response($message.' '.$reference, 503, $headers + ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        return response($bytes, 200, $headers + [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$record->number.'.pdf"',
        ]);
    }
}
