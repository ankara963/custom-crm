<?php

namespace App\Http\Controllers;

use App\Http\Requests\QuoteRequest;
use App\Models\Deal;
use App\Models\Quote;
use App\Models\QuoteRow;
use App\Support\BillingView;
use App\Support\QuoteTerms;
use App\Support\QuoteView;
use App\Support\QuoteWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response as HtmlResponse;
use Inertia\Inertia;
use Inertia\Response;

class QuoteController extends Controller
{
    private const JOB = [
        'contact:id,name,email,phone,do_not_contact_at',
        'service:id,name',
        'lead:id,stage,parked_at,converted_at',
    ];

    public function index(): Response
    {
        return Inertia::render('Quotes/Index', [
            'quotes' => Quote::whereHas('deal.lead')->whereHas('deal.contact')->whereHas('deal.service')
                ->with(['deal.contact:id,name', 'deal.service:id,name', 'deal.lead:id,stage,parked_at,converted_at', QuoteView::INVOICE])
                ->orderByRaw('coalesce(given_at, created_at) desc')->orderByDesc('id')
                ->get(['id', 'deal_id', 'version', 'status', 'amount_cents', 'given_at', 'declined_at', 'created_at', 'updated_at'])->each(QuoteView::describe(...)),
        ]);
    }

    public function edit(Deal $deal): Response|RedirectResponse
    {
        $deal->load([...self::JOB, 'currentQuote.rows', 'draft.rows']);
        abort_unless($deal->lead && $deal->contact && $deal->service, 404);
        if ($deal->contact->do_not_contact_at || $deal->follow_up_status !== 'active' || $deal->lead->parked_at || ! in_array($deal->lead->stage, ['New lead', 'Pending'], true)) {
            return redirect('/deals/'.$deal->id)->with('success', 'Quotes for this job are read-only.');
        }

        return Inertia::render('Quotes/Edit', ['deal' => $deal, 'maxRows' => QuoteTerms::MAX_ROWS]);
    }

    public function show(Quote $quote): Response
    {
        $quote->load(['rows', 'giver:id,name', 'creator:id,name', 'deal' => fn ($query) => $query->with(self::JOB)]);
        abort_unless($quote->deal?->lead && $quote->deal->contact && $quote->deal->service, 404);

        $billing = $quote->deal->current_quote_id === $quote->id ? app(BillingView::class)->deal($quote->deal) : null;
        QuoteView::describe($quote);
        $quote->deal->makeHidden(['currentQuote', 'invoice', 'signature']);

        return Inertia::render('Quotes/Show', [
            'billing' => $billing,
            'quote' => $quote,
            'previous' => $quote->deal->quotes()->where('version', '<', $quote->version)->where('status', 'given')
                ->orderByDesc('version')->with('rows')->first(),
        ]);
    }

    public function preview(Quote $quote): HtmlResponse
    {
        $quote->load(['rows', 'deal.contact:id,name,email,phone,do_not_contact_at', 'deal.service:id,name']);
        abort_unless($quote->deal?->contact && $quote->deal->service, 404);
        $deposit = $quote->rows->first()?->kind === 'deposit';

        return response()->view('quotes.preview', [
            'version' => $quote->version,
            'service' => $quote->deal->service->name,
            'customer' => $quote->deal->contact,
            'status' => $quote->declined_at ? 'Declined' : ucfirst($quote->status),
            'date' => ($quote->given_at ?? $quote->created_at)->setTimezone(config('leviosa.timezone'))->format('M j, Y'),
            'type' => $quote->payment_type === 'full' ? 'Pay in full' : 'Installments',
            'total' => QuoteTerms::dollars($quote->amount_cents),
            'rows' => $quote->rows->map(fn (QuoteRow $row) => [
                'label' => QuoteTerms::rowName($row->kind, $row->position, $deposit),
                'due' => $row->due_date->format('M j, Y'),
                'amount' => QuoteTerms::dollars($row->amount_cents),
            ]),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(QuoteRequest $request, Deal $deal, QuoteWorkflow $workflow): RedirectResponse
    {
        $result = $workflow->save($request, $deal);

        return to_route('quotes.show', $result['quote_id'])->with('success', 'Draft saved. Review the terms before marking this quote given.');
    }

    public function update(QuoteRequest $request, Quote $quote, QuoteWorkflow $workflow): RedirectResponse
    {
        $result = $workflow->save($request, $quote->deal()->firstOrFail(), $quote);

        return to_route('quotes.show', $result['quote_id'])->with('success', 'Draft updated.');
    }

    public function give(QuoteRequest $request, Quote $quote, QuoteWorkflow $workflow): RedirectResponse
    {
        $result = $workflow->give($request, $quote);

        return redirect('/deals/'.$result['deal_id'])->with('success', 'Quote marked as given. No message was sent.');
    }
}
