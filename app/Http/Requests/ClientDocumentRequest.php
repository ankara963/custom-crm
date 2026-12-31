<?php

namespace App\Http\Requests;

use App\Support\DocumentUpload;
use App\Support\SampleCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ClientDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->active && in_array($this->user()->role, ['employee', 'admin'], true);
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        $common = ['request_key' => ['required', 'uuid']];
        $version = ['version' => ['required', 'integer', 'min:1']];
        if ($this->routeIs('documents.evidence')) {
            return $common + $version + [
                'signature_id' => ['required', 'integer', 'min:1'],
                'quote_id' => ['required', 'integer', 'min:1'],
            ];
        }
        $common['category'] = ['required', 'string', Rule::in(array_keys(SampleCatalog::categories($this->user())))];
        if ($this->isMethod('patch')) {
            return $common + $version;
        }

        return $common + [
            'deal_id' => ['nullable', 'integer', 'min:1'],
            'quote_id' => ['nullable', 'integer', 'min:1', 'prohibited_unless:category,agreement'],
            'document' => ['required', ...DocumentUpload::rules(DocumentUpload::limits()['fileKb'])],
        ];
    }

    /** @return array<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->except([...array_keys($this->rules()), 'generation', '_token', '_method'])) {
                $validator->errors()->add('document', 'Remove unexpected fields or attachments.');
            }
        }];
    }
}
