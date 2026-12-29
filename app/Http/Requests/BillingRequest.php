<?php

namespace App\Http\Requests;

use App\Models\Deal;
use App\Support\BusinessClock;
use App\Support\LocalTime;
use App\Support\QuoteTerms;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class BillingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $deal = $this->route('deal');

        return $deal instanceof Deal && $this->user()?->active && in_array($this->user()->role, ['admin', 'employee'], true)
            && $deal->lead()->where('contact_id', $deal->contact_id)->exists() && $deal->contact()->exists();
    }

    /** @return array<string,list<string>> */
    public function rules(): array
    {
        $common = [
            'request_key' => ['required', 'uuid'],
            'quote_id' => ['required', 'integer', 'min:1'],
        ];
        if ($this->routeIs('billing.complete')) {
            return $common + [
                'confirmed' => ['accepted'],
                'note' => ['nullable', 'string', 'max:2000'],
                'callback' => ['sometimes', 'boolean'],
                'assignee_id' => ['exclude_unless:callback,true', 'required', 'integer', 'min:1'],
                'due_at' => ['exclude_unless:callback,true', 'required', 'string', 'max:16'],
                'due_offset' => ['exclude_unless:callback,true', 'nullable', 'string', 'max:6'],
            ];
        }
        $common['reference'] = ['required', 'string', 'max:160'];
        if ($this->routeIs('billing.signature')) {
            return $common + [
                'occurred_at' => ['required', 'string', 'max:16'],
                'offset' => ['nullable', 'string', 'max:6'],
            ];
        }

        return $common + [
            'received_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.app(BusinessClock::class)->now()->toDateString()],
            'amount' => ['required', 'string', 'max:12'],
        ];
    }

    public function messages(): array
    {
        return [
            'confirmed.accepted' => 'Confirm that work is complete.',
            'received_on.before_or_equal' => 'Use the demo date or an earlier date.',
            'received_on.date_format' => 'Choose a valid calendar date.',
            'amount.required' => 'Enter a positive USD payment.',
            'reference.required' => 'Enter a sample reference.',
        ];
    }

    /** Only server-normalized, action-specific fields belong in the retry identity. */
    public function command(): array
    {
        $fields = $this->safe()->except(['request_key']);
        $fields['quote_id'] = (int) $fields['quote_id'];
        $fields['deal_id'] = $this->route('deal')->id;
        if ($this->routeIs('billing.signature')) {
            $when = LocalTime::parse($fields['occurred_at'], $fields['offset'] ?? null);
            if ($when->gt(app(BusinessClock::class)->now())) {
                throw ValidationException::withMessages(['occurred_at' => 'Use the demo time or earlier.']);
            }
            $fields['occurred_at'] = $when->toDateTimeString();
            unset($fields['offset']);
        } elseif ($this->routeIs('billing.receipts')) {
            $fields['amount_cents'] = QuoteTerms::cents($fields['amount'], 'amount');
            unset($fields['amount']);
        } else {
            unset($fields['confirmed']);
            $fields['note'] ??= null;
            $fields['callback'] = $this->boolean('callback');
            if ($fields['callback']) {
                $fields['assignee_id'] = (int) $fields['assignee_id'];
                $fields['due_offset'] ??= null;
            }
        }

        return $fields;
    }
}
