<?php

namespace App\Http\Requests;

use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

class OutlookRequest extends FormRequest
{
    public const READS = ['check', 'folders', 'messages', 'message', 'follow-up', 'attachments', 'attachment', 'events', 'calendar'];

    public const WRITES = ['send', 'reply', 'forward', 'move', 'delete-message', 'draft', 'update-draft', 'send-draft', 'add-attachment', 'create-event', 'update-event', 'delete-event'];

    public function authorize(): bool
    {
        return $this->user()?->can('admin') === true;
    }

    public function validationData(): array
    {
        return $this->isMethodSafe() ? $this->query() : $this->json()->all();
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        $operation = $this->route('operation');
        $id = ['string', 'max:1024', 'regex:~^[A-Za-z0-9_+/=-]+$~D'];
        $message = ['message_id' => ['required', ...$id]];
        $event = ['event_id' => ['required', ...$id]];
        $page = ['cursor' => ['nullable', 'string', 'max:16384']];
        $write = in_array($operation, self::WRITES, true) ? [
            'confirmed' => ['required', 'accepted'],
            'request_key' => ['required', 'uuid'],
        ] : [];
        if (in_array($operation, ['send', 'draft', 'update-draft', 'add-attachment', 'send-draft', 'reply', 'forward'], true)) {
            $write['from'] = ['required', 'string', 'email:rfc', 'max:254'];
        }
        if (in_array($operation, ['update-draft', 'add-attachment', 'send-draft'], true)) {
            $write['version'] = ['required', 'string', 'size:64'];
        }
        if (in_array($operation, ['send', 'draft', 'reply'], true)) {
            $write += [
                'outreach' => ['sometimes', 'array:lead_id,contact_id,deal_id,version', 'required_array_keys:version'],
                'outreach.lead_id' => ['exclude_without:outreach', 'required_without:outreach.contact_id', 'integer', 'min:1', 'prohibits:outreach.contact_id'],
                'outreach.contact_id' => ['exclude_without:outreach', 'required_without:outreach.lead_id', 'integer', 'min:1'],
                'outreach.deal_id' => ['sometimes', 'integer', 'min:1'],
                'outreach.version' => ['required_with:outreach', 'string', 'size:64'],
            ];
        }
        $draft = in_array($operation, ['draft', 'update-draft'], true);
        $address = ['required', 'string', 'max:254', 'email:rfc', 'distinct:ignore_case', 'not_regex:/[\r\n]/'];
        $recipients = ['to' => [$draft ? 'present' : 'required', 'array', 'list', 'max:20'], 'to.*' => $address];
        $short = ['string', 'max:255', 'not_regex:/[\r\n]/'];
        $text = ['string', 'max:100000'];
        $date = ['date_format:Y-m-d\TH:i'];
        $editing = $operation === 'update-event';
        $times = [
            'start' => [$editing ? 'required_with:end' : 'required', ...$date],
            'end' => [$editing ? 'required_with:start' : 'required', ...$date, 'after:start'],
        ];

        return $write + match ($operation) {
            'check', 'sync' => [],
            'events', 'folders' => $page,
            'messages' => $page + ['folder_id' => ['nullable', ...$id]],
            'message' => [
                'with_context' => ['sometimes', 'boolean', 'prohibits:event_id'],
                'message_id' => ['required_without:event_id', 'prohibits:event_id,lead_id,contact_id', ...$id],
                'event_id' => ['required_without:message_id', 'integer', 'min:1'],
                'lead_id' => ['required_without_all:message_id,contact_id', 'integer', 'min:1', 'prohibits:contact_id'],
                'contact_id' => ['required_without_all:message_id,lead_id', 'integer', 'min:1'],
            ],
            'follow-up' => $message + ['recipient' => ['required', 'integer', 'min:0']],
            'delete-message', 'send-draft' => $message,
            'attachments' => $message + $page,
            'attachment' => $message + ['attachment_id' => ['required', ...$id]],
            'send', 'draft', 'update-draft' => $recipients + [
                'subject' => [$draft ? 'nullable' : 'required', ...$short],
                'body' => [$draft ? 'nullable' : 'required', ...$text],
            ] + ($operation === 'update-draft' ? $message : []),
            'reply' => $message + ['to' => ['required', 'array', 'list', 'size:1'], 'to.*' => $address, 'comment' => ['required', ...$text]],
            'forward' => $message + $recipients + ['comment' => ['nullable', ...$text]],
            'move' => $message + ['destination_id' => ['required', ...$id]],
            'add-attachment' => $message + [
                'name' => ['required', 'string', 'max:180', 'not_in:.,..', 'not_regex:~[/\\\\\x00-\x1f\x7f]~'],
                'content_bytes' => ['bail', 'required', 'string', 'max:2097152'],
            ],
            'calendar' => $page + [
                'from' => ['required', 'date_format:Y-m-d'],
                'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            ],
            'availability' => $times + [
                'schedules' => ['required', 'array', 'list', 'max:20'],
                'schedules.*' => $address,
                'interval' => ['required', 'integer', 'between:5,1440'],
            ],
            'delete-event' => $event,
            'create-event', 'update-event' => $times + [
                'subject' => [...($editing ? ['sometimes'] : []), 'required', ...$short],
                'location' => ['nullable', ...$short],
            ] + ($editing ? $event : ['body' => ['nullable', ...$text]]),
        };
    }

    /** @return array<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $fields = $validator->validated();
            $operation = $this->route('operation');
            if (in_array($operation, ['send', 'reply', 'forward'], true)) {
                foreach (['body', 'comment', 'subject'] as $field) {
                    if (str_contains($fields[$field] ?? '', '{{') || str_contains($fields[$field] ?? '', '}}')) {
                        $validator->errors()->add($field, 'Resolve the remaining template fields before sending.');
                    }
                }
            }
            if ($operation === 'update-event' && ! array_intersect(['subject', 'start', 'location'], array_keys($fields))) {
                $validator->errors()->add('subject', 'Change at least one event field.');
            }
            if ($operation === 'calendar' && CarbonImmutable::parse($fields['from'], 'UTC')->addDays(89)->toDateString() < $fields['to']) {
                $validator->errors()->add('to', 'Choose a range of up to 90 days.');
            }
            if (isset($fields['start'])) {
                try {
                    $start = LocalTime::parse($fields['start'], field: 'start');
                    $end = LocalTime::parse($fields['end'], field: 'end');
                    if ($operation === 'availability' && $start->addDays(60) < $end) {
                        $validator->errors()->add('end', 'Check availability for up to 60 days at a time.');
                    }
                } catch (ValidationException $exception) {
                    $validator->errors()->merge($exception->errors());
                }
            }
            if ($operation === 'add-attachment') {
                $bytes = base64_decode($fields['content_bytes'], true);
                if ($bytes === false || $bytes === '' || base64_encode($bytes) !== $fields['content_bytes']) {
                    $validator->errors()->add('content_bytes', 'Choose a valid nonempty file up to 1.5 MiB.');
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'confirmed.accepted' => 'Review and confirm this Outlook action.',
            'content_bytes.max' => 'Choose a file up to 1.5 MiB.',
            'name.not_regex' => 'Choose a filename without a path.',
        ];
    }
}
