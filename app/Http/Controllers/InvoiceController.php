<?php

namespace App\Http\Controllers;

use App\Models\Deal;
use App\Models\Invoice;
use App\Support\BillingView;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    public function __construct(private readonly BillingView $view) {}

    public function index(Request $request): Response
    {
        $q = trim(Str::limit($request->string('q', '', true)->value(), 120, ''));
        $customer = $request->integer('customer', strict: true);
        $status = in_array($request->query('status'), ['Unpaid', 'Part paid', 'Paid'], true) ? $request->query('status') : '';
        $overdue = $request->boolean('overdue');
        $customers = $this->view->invoices()->orderBy('issued_on', 'desc')->orderByDesc('id')
            ->get(['contact_id', 'customer_name'])->unique('contact_id')->sortBy('customer_name')->values();
        $items = $this->view->invoices()->with(BillingView::RELATIONS)
            ->when($customer, fn ($query) => $query->where('contact_id', $customer))
            ->when($q !== '', fn ($query) => $query->whereRaw('instr(lower(number), ?) > 0', [Str::lower($q)]))
            ->latest('issued_on')->latest('id')->get()
            ->map(fn (Invoice $invoice) => $this->view->invoice($invoice))
            ->filter(fn ($row) => $row && (! $status || $status === $row['status']) && (! $overdue || $row['overdue_cents'] > 0));
        $total = $items->count();
        $pages = max(1, (int) ceil($total / 20));
        $page = min($pages, max(1, $request->integer('page', 1, true)));

        return Inertia::render('Invoices/Index', [
            'invoices' => $items->forPage($page, 20)->values(),
            'customers' => $customers, 'total' => $total, 'pages' => $pages,
            'filters' => compact('q', 'customer', 'status', 'overdue', 'page'),
        ]);
    }

    public function show(Invoice $invoice): Response
    {
        $invoice = $this->view->invoices()->with([...BillingView::RELATIONS, 'deal.lead', 'deal.signature'])
            ->findOrFail($invoice->id);
        $detail = $this->view->invoice($invoice, true);
        abort_unless($detail, 404);

        return Inertia::render('Invoices/Show', [
            'invoice' => $detail,
            'billing' => $this->view->deal($invoice->deal, $detail),
            'signature' => $invoice->deal->signature?->only(['reference', 'occurred_at']),
            'job' => $invoice->deal->only(['id', 'name']),
        ]);
    }

    public function terms(Deal $deal): JsonResponse
    {
        abort_unless($deal->lead && $deal->contact && $deal->service, 404);

        return response()->json($this->view->deal($deal))->header('Cache-Control', 'private, no-store');
    }
}
