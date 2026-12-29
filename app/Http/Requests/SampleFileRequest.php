<?php

namespace App\Http\Requests;

use App\Support\SampleCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SampleFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->active && in_array($this->user()->role, ['employee', 'admin'], true);
    }

    /** @return array<string,array<mixed>> */
    public function rules(): array
    {
        $common = ['request_key' => ['required', 'uuid']];
        $version = ['version' => ['required', 'integer', 'min:1']];
        $category = ['category' => ['required', 'string', Rule::in(array_keys(SampleCatalog::categories($this->user())))]];
        if ($this->isMethod('delete')) {
            return $common + $version + ['confirmed' => ['accepted']];
        }
        if ($this->isMethod('patch')) {
            return $common + $version + $category;
        }

        return $common + $category + [
            'template' => ['required', 'string', Rule::in(array_keys(SampleCatalog::templates($this->user())))],
            'deal_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $extras = $this->except([...array_keys($this->rules()), 'generation', '_token', '_method']);
            if ($extras || $this->allFiles()) {
                $validator->errors()->add('sample', 'Only catalog selections are supported. Remove extra fields or attachments.');
            }
        }];
    }
}
