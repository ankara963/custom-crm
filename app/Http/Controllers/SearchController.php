<?php

namespace App\Http\Controllers;

use App\Models\Broker;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Quote;
use App\Support\BillingView;
use App\Support\ContactKeys;
use App\Support\QuoteView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $input = $request->validate(['q' => ['required', 'string', 'max:120']]);
        $term = Str::lower($input['q']);
        $phone = preg_match('/^[+()\d\s.\-]+$/', $term) ? ContactKeys::phone($term) : null;

        $match = function (Builder $query) use ($term, $phone): void {
            $query->whereRaw('instr(lower(name), ?) > 0', [$term])
                ->orWhereRaw('instr(normalized_email, ?) > 0', [$term]);
            if ($phone) {
                $query->orWhereRaw('instr(normalized_phone, ?) > 0', [$phone]);
            }
        };

        $leads = Lead::where($match)->with(['owner:id,name', 'broker:id,name'])
            ->latest('entered_at')->latest('id')->limit(6)
            ->get(['id', 'name', 'email', 'phone', 'owner_id', 'broker_id', 'source', 'stage', 'parked_at']);
        $contacts = Contact::where($match)->orderBy('name')->orderBy('id')->limit(4)
            ->get(['id', 'name', 'email', 'phone']);
        $brokers = Broker::whereRaw('instr(lower(name), ?) > 0', [$term])->orderBy('name')
            ->limit(4)->get(['id', 'name', 'active']);

        $jobs = Deal::whereHas('contact')->whereHas('service')->whereHas('lead')
            ->with(['contact:id,name', 'lead:id,stage,converted_at,parked_at']);
        $deals = $this->matchingJobs(clone $jobs, $term)
            ->latest('converted_at')->latest('id')->limit(4)->get(['id', 'name', 'contact_id', 'lead_id'])
            ->map(fn (Deal $deal) => $deal->only('id', 'name') + [
                'customer_name' => $deal->contact->name, 'stage' => $deal->lead->stage,
            ]);

        $quotes = $this->matchingQuotes($jobs, $term);

        $invoices = app(BillingView::class)->invoices()
            ->where(fn (Builder $rows) => $rows->whereRaw('instr(lower(number), ?) > 0', [$term])->orWhereRaw('instr(lower(customer_name), ?) > 0', [$term]))
            ->latest('issued_on')->latest('id')->limit(4)->get(['id', 'number as name', 'customer_name']);

        return response()->json(compact('leads', 'contacts', 'brokers', 'deals', 'quotes', 'invoices'))->header('Cache-Control', 'private, no-store');
    }

    private function matchingJobs(Builder $jobs, string $term): Builder
    {
        return $jobs->where(fn (Builder $match) => $match
            ->whereRaw('instr(lower(deals.name), ?) > 0', [$term])
            ->orWhereHas('contact', fn (Builder $contacts) => $contacts->whereRaw('instr(lower(contacts.name), ?) > 0', [$term])));
    }

    private function matchingQuotes(Builder $jobs, string $term): array
    {
        $query = Quote::with(['deal.contact:id,name', 'deal.lead:id,stage,converted_at,parked_at']);
        if (preg_match('/^(?:quote\s*#?|#)\s*(\d+)$/u', $term, $id)) {
            $query->whereKey($id[1]);
        } elseif (preg_match('/^(?:(.+?)\s*(?:·\s*|\s+))?v(?:ersion)?\s*(\d+)$/u', $term, $version)) {
            $query->where('version', $version[2]);
            if ($version[1] !== '') {
                $this->matchingJobs($jobs, $version[1]);
            }
        } else {
            $this->matchingJobs($jobs, $term);
        }

        return $query->whereIn('deal_id', $jobs->select('id'))->latest('id')->limit(4)
            ->get(['id', 'deal_id', 'version', 'status', 'declined_at'])
            ->map(fn (Quote $quote) => [
                'id' => $quote->id, 'name' => "Quote #{$quote->id} · Version {$quote->version}",
                'version' => $quote->version, 'display_state' => QuoteView::state($quote),
                'job' => $quote->deal->name, 'customer_name' => $quote->deal->contact->name,
            ])->all();
    }
}
