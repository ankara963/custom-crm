<?php

namespace App\Http\Requests;

use App\Models\DemoCall;
use App\Support\CommunicationPreview;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PreviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->active && in_array($this->user()->role, ['admin', 'employee'], true);
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        $positive = ['required', 'integer', 'min:1'];
        $session = ['session_id' => ['required', 'uuid']];
        $failure = ['simulate_failure' => CommunicationPreview::qaControls() ? ['sometimes', 'boolean'] : ['prohibited']];

        return ['request_key' => ['required', 'uuid']] + match ($this->route('operation')) {
            'start' => [
                'outreach_version' => ['sometimes', 'string', 'size:64'],
                'cold' => ['sometimes', 'boolean'],
                'task_id' => ['nullable', 'integer', 'min:1', 'prohibited_if:cold,true'],
                'revision' => ['required_with:task_id', 'nullable', 'integer', 'min:1'],
            ],
            'end','cancel' => $session,
            'finish' => $session + $failure + [
                'outcome' => ['required', Rule::in(DemoCall::OUTCOMES)],
                'summary' => ['nullable', 'string', 'max:2000'],
                'next' => ['required', Rule::in($this->input('outcome') === 'No answer' ? ['stop', 'callback'] : ['none', 'stop', 'callback'])],
            ] + match ($this->input('next')) {
                'callback' => [
                    'assignee_id' => $positive,
                    'due_at' => ['required', 'string', 'max:16'],
                    'due_offset' => ['nullable', 'string', 'max:6'],
                ],
                'stop' => ['reason' => ['required', 'string', 'max:500']],
                default => [],
            },
            'draft' => $failure + [
                'draft_id' => ['required_with:revision', 'nullable', 'integer', 'min:1'],
                'revision' => ['required_with:draft_id', 'nullable', 'integer', 'min:1'],
                'recipient' => ['required', 'string', 'max:254', 'email:rfc', 'regex:/^[A-Z0-9._+-]+@example\.test$/iD'],
                'subject' => ['required', 'string', 'max:200', 'not_regex:/[\r\n]/'],
                'body' => ['required', 'string', 'max:4000'],
                'quote_id' => ['nullable', 'integer', 'min:1'],
            ],
            'send','reply' => ['draft_id' => $positive, 'revision' => $positive],
        };
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'recipient.regex' => 'Use a fictional address ending in @example.test.',
            'next.required' => 'Schedule a callback or give a reason to stop.',
            'next.in' => 'Schedule a callback or give a reason to stop.',
            'reason.required' => 'Explain why no further attempts are needed.',
        ];
    }
}
