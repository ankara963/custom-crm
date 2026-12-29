<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->active && in_array($this->user()->role, ['admin', 'employee'], true);
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        $staff = ['required', 'integer', 'min:1'];
        $due = [
            'due_at' => ['required', 'string', 'max:16'],
            'due_offset' => ['nullable', 'string', 'max:6'],
        ];
        $revision = ['revision' => ['required', 'integer', 'min:1']];
        $reason = ['reason' => ['required', 'string', 'max:500']];
        $subject = ['subject' => ['required', 'string', 'max:200']];
        $cold = ['cold' => ['sometimes', 'boolean']];

        if ($this->routeIs('tasks.store')) {
            return $subject + $cold + $due + [
                'kind' => ['required', Rule::in(['task', 'call'])],
                'assignee_id' => $staff,
            ];
        }

        if ($this->routeIs('tasks.change')) {
            return $revision + match ($this->route('action')) {
                'reschedule' => $due,
                'reassign' => ['assignee_id' => $staff],
                'cancel' => $reason,
                'complete' => ['disposition' => ['nullable', 'string', 'max:500']],
            };
        }

        $kind = ['kind' => ['required', Rule::in(['call', 'email', 'note'])]];
        if ($this->input('kind') === 'note') {
            return $kind + ['summary' => ['required', 'string', 'max:4000']];
        }

        $interaction = $kind + [
            'direction' => ['required', Rule::in(['inbound', 'outbound'])],
            'occurred_at' => ['required', 'string', 'max:16'],
            'occurred_offset' => ['nullable', 'string', 'max:6'],
            'participant_id' => $staff,
            'summary' => ['nullable', 'string', 'max:2000'],
        ];
        if ($this->input('kind') === 'email') {
            return $interaction + $subject + ['outcome' => ['required', 'string', 'max:100']];
        }

        $call = $interaction + $cold + [
            'outcome' => ['required', Rule::in(config('leviosa.call_outcomes'))],
            'task_id' => ['nullable', 'integer', 'min:1', 'prohibited_if:cold,true'],
            'next' => $this->input('outcome') === 'No answer'
                ? ['required', Rule::in(['callback', 'stop'])]
                : ['nullable', Rule::in(['callback', 'stop', 'none'])],
        ];
        if ($this->filled('task_id')) {
            $call += $revision;
        }

        return $call + match ($this->input('next')) {
            'callback' => $due + ['assignee_id' => $staff],
            'stop' => $reason,
            default => [],
        };
    }

    public function messages(): array
    {
        return [
            'next.required' => 'Schedule a later callback or stop attempts with a reason.',
            'next.in' => 'Schedule a later callback or stop attempts with a reason.',
            'assignee_id.required' => 'Select a team member for this task.',
            'participant_id.required' => 'Select the staff member who took part.',
            'reason.required' => 'Leave a short reason for this decision.',
            'summary.required' => 'Write a note before saving.',
        ];
    }
}
