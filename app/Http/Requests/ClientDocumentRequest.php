<?php

namespace App\Http\Requests;

use App\Support\SampleCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ClientDocumentRequest extends FormRequest
{
    public static function uploadLimitKb(): int
    {
        $limit = config('leviosa.document_max_kb');
        $fileBytes = ini_parse_quantity(ini_get('upload_max_filesize'));
        $postBytes = ini_parse_quantity(ini_get('post_max_size'));

        if ($fileBytes > 0) {
            $limit = min($limit, intdiv($fileBytes, 1024));
        }
        if ($postBytes > 0) {
            // The multipart body also carries the filename, boundaries and CRM fields.
            $limit = min($limit, intdiv($postBytes, 1024) - 8);
        }

        return max(0, $limit);
    }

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
            'document' => ['bail', 'required', 'file', 'max:'.self::uploadLimitKb(), 'extensions:pdf,jpg,jpeg,png'],
        ];
    }

    /** @return array<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->except([...array_keys($this->rules()), 'generation', '_token', '_method'])) {
                $validator->errors()->add('document', 'Remove unexpected fields or attachments.');
            }
            if (! $this->routeIs('documents.store') || $validator->errors()->isNotEmpty()) {
                return;
            }
            $file = $this->file('document');
            $name = $file->getClientOriginalName();
            if (! mb_check_encoding($name, 'UTF-8') || mb_strlen($name) > 200 || preg_match('/[\p{C}\/\\\\]/u', $name)) {
                $validator->errors()->add('document', 'Use a shorter file name without special control characters.');

                return;
            }

            $path = $file->getRealPath();
            $type = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
            $extension = strtolower($file->getClientOriginalExtension());
            $tail = file_get_contents($path, false, null, max(0, $file->getSize() - 1024));
            $valid = match ($type) {
                'application/pdf' => $extension === 'pdf' && str_starts_with(file_get_contents($path, false, null, 0, 5), '%PDF-')
                    && str_ends_with(rtrim($tail), '%%EOF'),
                'image/jpeg' => in_array($extension, ['jpeg', 'jpg'], true) && (@getimagesize($path)[2] ?? null) === IMAGETYPE_JPEG
                    && str_ends_with(rtrim($tail), "\xff\xd9"),
                'image/png' => $extension === 'png' && (@getimagesize($path)[2] ?? null) === IMAGETYPE_PNG
                    && str_ends_with(rtrim($tail), "\x00\x00\x00\x00IEND\xae\x42\x60\x82"),
                default => false,
            };
            if (! $valid) {
                $validator->errors()->add('document', 'Choose a complete PDF, JPEG or PNG with a matching file extension.');
            }
        }];
    }
}
