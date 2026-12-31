<?php

namespace App\Http\Requests;

use App\Support\BusinessClock;
use App\Support\DocumentUpload;
use App\Support\LeadIntake;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class LeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->active && in_array($this->user()->role, ['admin', 'employee'], true);
    }

    /** @return array<string, array<mixed>> */
    public function rules(BusinessClock $clock): array
    {
        $full = $this->isMethod('post') && $this->has('intake');
        $base = [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', $full ? 'required' : 'required_without:phone', 'string', 'max:254', 'email:rfc'],
            'phone' => [
                'nullable', $full ? 'required' : 'required_without:email', 'string', 'max:40',
                'regex:/^\+?(?:[ ().-]*[0-9]){7,15}[ ().-]*$/D',
            ],
            'service_id' => ['nullable', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:4000'],
            'next_action' => ['nullable', 'required_with:next_action_date', 'string', 'max:200'],
            'next_action_date' => ['nullable', 'date_format:Y-m-d'],
            'separate' => ['sometimes', 'boolean'],
        ];

        if ($this->isMethod('patch')) {
            return $base + [
                'version' => ['required', 'integer', 'min:1'],
                'intake' => ['prohibited'],
                'id_document' => ['prohibited'],
                'proof_of_address' => ['prohibited'],
            ];
        }

        $base['next_action'][] = 'required_if:next_action_type,call';
        $base['next_action_date'][] = 'prohibited_if:next_action_type,call';

        return $base + $this->intakeRules($full, $clock) + [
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

    /** @return array<string, array<mixed>> */
    private function intakeRules(bool $full, BusinessClock $clock): array
    {
        $files = $full ? ['nullable', ...DocumentUpload::rules(LeadIntake::uploadLimits()['fileKb'])] : ['prohibited'];
        $rules = array_fill_keys(LeadIntake::DOCUMENTS, $files);
        if (! $full) {
            return $rules;
        }

        $rules += [
            'intake' => ['required', 'array:ssn,dob,address,mothers_maiden_name,other,'.implode(',', LeadIntake::BUREAUS)],
            'intake.ssn' => ['required', 'string', 'regex:/^([0-9]{9}|[0-9]{3}-[0-9]{2}-[0-9]{4})$/D'],
            'intake.dob' => ['required', 'date_format:Y-m-d', 'before:'.$clock->now()->toDateString()],
            'intake.address' => ['required', 'string', 'max:500'],
            'intake.mothers_maiden_name' => ['required', 'string', 'max:150'],
            'intake.other' => ['nullable', 'string', 'max:4000'],
        ];
        foreach (LeadIntake::BUREAUS as $bureau) {
            $key = "intake.{$bureau}";
            $rules[$key] = ['nullable', 'array:username,password'];
            $rules["{$key}.username"] = ['nullable', "required_with:{$key}.password", 'string', 'max:254'];
            $rules["{$key}.password"] = ['nullable', "required_with:{$key}.username", 'string', 'max:255'];
        }

        return $rules;
    }

    /** @return array<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->has('intake')) {
                return;
            }

            $total = 0;
            foreach (LeadIntake::DOCUMENTS as $key) {
                $total += $this->file($key)?->getSize() ?? 0;
            }
            $limit = LeadIntake::uploadLimits()['totalKb'];
            if ($total > $limit * 1024) {
                $validator->errors()->add('attachments', "Choose files totaling up to {$limit} KB.");
            }
        }];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'intake.ssn' => 'SSN',
            'intake.dob' => 'date of birth',
            'intake.address' => 'address',
            'intake.mothers_maiden_name' => 'mother’s maiden name',
            'intake.other' => 'other details',
            'intake.*.username' => 'username',
            'intake.*.password' => 'password',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'phone.required' => 'Enter a mobile number.',
            'email.required' => 'Enter an email address.',
            'intake.ssn.regex' => 'Enter a nine-digit SSN, with or without hyphens.',
            'intake.dob.before' => 'Enter a date of birth before today.',
            'intake.*.username.required_with' => 'Enter the username for this login.',
            'intake.*.password.required_with' => 'Enter the password for this login.',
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
