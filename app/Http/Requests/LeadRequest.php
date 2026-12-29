<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->active && in_array($this->user()->role, ['admin', 'employee'], true);
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        $base = [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'required_without:phone', 'string', 'max:254', 'email:rfc'],
            'phone' => [
                'nullable', 'required_without:email', 'string', 'max:40',
                'regex:/^\+?(?:[ ().-]*[0-9]){7,15}[ ().-]*$/D',
            ],
            'service_id' => ['nullable', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:4000'],
            'next_action' => ['nullable', 'required_with:next_action_date', 'string', 'max:200'],
            'next_action_date' => ['nullable', 'date_format:Y-m-d'],
            'separate' => ['sometimes', 'boolean'],
        ];

        if ($this->isMethod('patch')) {
            return $base + ['version' => ['required', 'integer', 'min:1']];
        }

        $base['next_action'][] = 'required_if:next_action_type,call';
        $base['next_action_date'][] = 'prohibited_if:next_action_type,call';

        return $base + [
            'next_action_type' => ['sometimes', 'in:task,call'],
            'due_at' => ['exclude_unless:next_action_type,call', 'required', 'string', 'max:16'],
            'due_offset' => ['exclude_unless:next_action_type,call', 'nullable', 'string', 'max:6'],
            'assignee_id' => ['exclude_unless:next_action_type,call', 'required', 'integer', 'min:1'],
            'request_key' => ['required', 'uuid'],
            'source' => ['required', Rule::in(['broker', 'direct', 'unknown'])],
            'broker_id' => ['exclude_unless:source,broker', 'required', 'integer', 'min:1'],
            'owner_id' => ['required', 'integer', 'min:1'],
            'contact_id' => ['nullable', 'integer', 'min:1'],
            'save_and_new' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'email.required_without' => 'Enter an email address or phone number.',
            'phone.required_without' => 'Enter an email address or phone number.',
            'phone.regex' => 'Use a phone number with 7 to 15 digits.',
            'source.required' => 'Choose how this lead found you.',
            'broker_id.required' => 'Choose the referring broker.',
            'next_action.required_if' => 'Describe the call to schedule.',
            'due_at.required' => 'Choose when to call.',
            'assignee_id.required' => 'Choose who will make the call.',
            'next_action.required_with' => 'Describe the action due on this date.',
        ];
    }
}
