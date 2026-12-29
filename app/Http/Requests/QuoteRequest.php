<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class QuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->active && in_array($this->user()->role, ['admin', 'employee'], true);
    }

    /** @return array<string,list<string>> */
    public function rules(): array
    {
        $rules = [
            'stage' => ['prohibited'],
            'status' => ['prohibited'],
            'amount_cents' => ['prohibited'],
            'given_by' => ['prohibited'],
            'created_by' => ['prohibited'],
            'request_key' => ['required', 'uuid'],
            'deal_version' => ['required', 'integer', 'min:1'],
            'current_quote_id' => ['present', 'nullable', 'integer', 'min:1'],
            'revision' => [$this->route('quote') ? 'required' : 'prohibited', 'integer', 'min:1'],
        ];
        if ($this->routeIs('quotes.give')) {
            return $rules + [
                'channel' => ['required', 'string', 'in:phone,email,in_person,other'],
                'occurred_at' => ['required', 'string', 'max:30'],
                'offset' => ['nullable', 'string', 'max:6'],
                'amount' => ['prohibited'],
                'rows' => ['prohibited'],
                'payment_type' => ['prohibited'],
            ];
        }

        return $rules + [
            'amount' => ['required', 'string'],
            'payment_type' => ['required', 'string'],
            'rows' => ['required', 'array'],
            'private_notes' => ['nullable', 'string', 'max:4000'],
        ];
    }
}
