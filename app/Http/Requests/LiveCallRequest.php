<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LiveCallRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->active && in_array($this->user()->role, ['admin', 'employee'], true);
    }

    public function rules(): array
    {
        $base = [
            'generation' => ['required', 'uuid'],
            'request_key' => ['required', 'uuid'],
        ];

        return $base + match ($this->route()->getName()) {
            'calls.start' => [
                'outreach_version' => ['required', 'string', 'size:64'],
                'cold' => ['sometimes', 'boolean'],
                'task_id' => ['nullable', 'integer', 'min:1', 'prohibited_if:cold,true'],
                'revision' => ['required_with:task_id', 'nullable', 'integer', 'min:1'],
            ],
            'calls.follow-up' => [
                'notes' => ['required_unless:callback,true', 'nullable', 'string', 'max:2000'],
                'callback' => ['sometimes', 'boolean'],
                'assignee_id' => ['exclude_unless:callback,true', 'required', 'integer', 'min:1'],
                'due_at' => ['exclude_unless:callback,true', 'required', 'string', 'max:16'],
                'due_offset' => ['exclude_unless:callback,true', 'nullable', 'string', 'max:6'],
            ],
            default => [],
        };
    }
}
