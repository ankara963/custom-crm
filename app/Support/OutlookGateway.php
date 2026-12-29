<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Arr;

final class OutlookGateway
{
    private const MAIL_FIELDS = 'id,subject,from,toRecipients,receivedDateTime,isRead,isDraft,bodyPreview,hasAttachments,parentFolderId';

    private const EVENT_FIELDS = 'id,subject,start,end,location,isAllDay,isCancelled,isOrganizer,type,attendees';

    private const UTC = ['Prefer' => 'outlook.timezone="UTC"'];

    public function __construct(private readonly OutlookForwarder $forwarder) {}

    public function check(): void
    {
        $result = $this->forwarder->request('GET', '/me/messages', ['$top' => 1, '$select' => 'id']);
        $this->rows($result);
    }

    /** @return list<string> */
    public function draftRecipients(string $id): array
    {
        $result = $this->forwarder->request('GET', '/me/messages/'.rawurlencode($id), [
            '$select' => 'id,isDraft,toRecipients,ccRecipients,bccRecipients',
        ]);
        $message = $result['data'];
        if (($message['id'] ?? null) !== $id || ($message['isDraft'] ?? false) !== true
            || ! empty($message['ccRecipients']) || ! empty($message['bccRecipients'])
            || ! is_array($message['toRecipients'] ?? null) || count($message['toRecipients']) !== 1) {
            return [];
        }

        return [$message['toRecipients'][0]['emailAddress']['address'] ?? ''];
    }

    /** @return array{status:int,data:array,cursor:?string} */
    public function read(string $operation, array $fields): array
    {
        $message = '/me/messages/'.rawurlencode($fields['message_id'] ?? '');
        $folder = empty($fields['folder_id']) ? '/me' : '/me/mailFolders/'.rawurlencode($fields['folder_id']);
        $events = ['$select' => self::EVENT_FIELDS, '$top' => 25];
        [$path, $query, $headers] = match ($operation) {
            'folders' => ['/me/mailFolders', ['$select' => 'id,displayName,totalItemCount,unreadItemCount', '$top' => 50], []],
            'messages' => [$folder.'/messages', ['$select' => self::MAIL_FIELDS, '$top' => 20, '$orderby' => 'receivedDateTime desc'], []],
            'message' => [$message, ['$select' => self::MAIL_FIELDS.',replyTo,ccRecipients,bccRecipients,body'], []],
            'attachments' => [$message.'/attachments', ['$select' => 'id,name,size,contentType,isInline', '$top' => 30], []],
            'attachment' => [$message.'/attachments/'.rawurlencode($fields['attachment_id']), [], []],
            'events' => ['/me/events', $events, self::UTC],
            'calendar' => ['/me/calendarView', $events + [
                'startDateTime' => CarbonImmutable::parse($fields['from'], config('leviosa.timezone'))->toIso8601String(),
                'endDateTime' => CarbonImmutable::parse($fields['to'], config('leviosa.timezone'))->addDay()->toIso8601String(),
                '$orderby' => 'start/dateTime',
            ], self::UTC],
        };
        $result = $this->forwarder->request('GET', $path, $query, cursor: $fields['cursor'] ?? null, headers: $headers);
        if (in_array($operation, ['message', 'attachment'], true)) {
            if (! is_string($result['data']['id'] ?? null)) {
                throw OutlookException::unconfirmed(false, 'invalid_response');
            }
            $data = $result['data'];
            if ($operation === 'attachment') {
                if (! is_string($data['contentBytes'] ?? null) || ($data['@odata.type'] ?? '#microsoft.graph.fileAttachment') !== '#microsoft.graph.fileAttachment') {
                    throw new OutlookException(422, 'unsupported_attachment', 'Open this attachment in Outlook. Only files can be downloaded here.');
                }
                $result['data'] = Arr::only($data, ['id', 'name', 'contentBytes', 'size', 'contentType']);
            } else {
                $result['data'] = Arr::only($data, explode(',', $query['$select']));
                $result['data']['body'] = $this->plainBody($data['body'] ?? []);
            }

            return $result;
        }

        $result['data'] = ['value' => array_map(function (array $row) use ($operation, $query): array {
            $item = Arr::only($row, explode(',', $query['$select']));
            if ($operation === 'calendar' || $operation === 'events') {
                return $this->localTimes($item);
            }

            return $item;
        }, $this->rows($result))];

        return $result;
    }

    /** @return array{status:int,data:array,cursor:null} */
    public function availability(array $fields): array
    {
        $result = $this->forwarder->request('POST', '/me/calendar/getSchedule', body: [
            'schedules' => $fields['schedules'],
            'startTime' => $this->dateTime($fields['start']),
            'endTime' => $this->dateTime($fields['end']),
            'availabilityViewInterval' => (int) $fields['interval'],
        ], headers: self::UTC);
        $result['data'] = ['value' => array_map(function (array $row): array {
            $schedule = Arr::only($row, ['scheduleId', 'availabilityView']);
            if (! empty($row['error'])) {
                $schedule['error'] = ['message' => 'Outlook could not check this calendar.'];
            }
            $schedule['scheduleItems'] = array_map(fn (array $item): array => $this->localTimes(
                Arr::only($item, ['start', 'end', 'status', 'location', 'subject'])
            ), $row['scheduleItems'] ?? []);

            return $schedule;
        }, $this->rows($result))];

        return $result;
    }

    /** @return array{status:int,data:?array,cursor:null} */
    public function write(string $operation, #[\SensitiveParameter] array $fields): array
    {
        $message = '/me/messages/'.rawurlencode($fields['message_id'] ?? '');
        $event = '/me/events/'.rawurlencode($fields['event_id'] ?? '');
        [$method, $path, $body] = match ($operation) {
            'send' => ['POST', '/me/sendMail', ['message' => $this->mail($fields)]],
            'draft' => ['POST', '/me/messages', $this->mail($fields)],
            'update-draft' => ['PATCH', $message, $this->mail($fields)],
            'send-draft' => ['POST', $message.'/send', null],
            'reply' => ['POST', $message.'/reply', ['comment' => $fields['comment']]],
            'forward' => ['POST', $message.'/forward', [
                'comment' => $fields['comment'] ?? '',
                'toRecipients' => $this->recipients($fields['to']),
            ]],
            'move' => ['POST', $message.'/move', ['destinationId' => $fields['destination_id']]],
            'delete-message' => ['DELETE', $message, null],
            'add-attachment' => ['POST', $message.'/attachments', [
                '@odata.type' => '#microsoft.graph.fileAttachment',
                'name' => $fields['name'],
                'contentType' => (new \finfo(FILEINFO_MIME_TYPE))->buffer(base64_decode($fields['content_bytes'])) ?: 'application/octet-stream',
                'contentBytes' => $fields['content_bytes'],
            ]],
            'create-event' => ['POST', '/me/events', $this->event($fields) + ['transactionId' => strtolower($fields['request_key'])]],
            'update-event' => ['PATCH', $event, $this->event($fields)],
            'delete-event' => ['DELETE', $event, null],
        };
        $result = $this->forwarder->request($method, $path, body: $body);
        $id = $result['data']['id'] ?? null;
        $result['data'] = is_string($id) ? ['id' => $id] : null;

        return $result;
    }

    private function mail(array $fields): array
    {
        return [
            'subject' => $fields['subject'] ?? '',
            'body' => ['contentType' => 'Text', 'content' => $fields['body'] ?? ''],
            'toRecipients' => $this->recipients($fields['to']),
        ];
    }

    private function recipients(array $addresses): array
    {
        return array_map(fn (string $address): array => ['emailAddress' => ['address' => $address]], $addresses);
    }

    private function event(array $fields): array
    {
        $event = Arr::only($fields, ['subject']);
        if (isset($fields['start'])) {
            $event['start'] = $this->dateTime($fields['start']);
            $event['end'] = $this->dateTime($fields['end']);
        }
        if (array_key_exists('location', $fields)) {
            $event['location'] = ['displayName' => $fields['location'] ?? ''];
        }
        if (isset($fields['body'])) {
            $event['body'] = ['contentType' => 'Text', 'content' => $fields['body']];
        }

        return $event;
    }

    private function dateTime(string $local): array
    {
        return ['dateTime' => $local.':00', 'timeZone' => config('leviosa.timezone')];
    }

    private function localTimes(array $item): array
    {
        foreach (['start', 'end'] as $key) {
            $time = $item[$key] ?? [];
            if (! is_string($time['dateTime'] ?? null) || ! preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d/', $time['dateTime'])) {
                throw OutlookException::unconfirmed(false, 'invalid_response');
            }
            try {
                $date = CarbonImmutable::parse($time['dateTime'], new DateTimeZone($time['timeZone'] ?? 'UTC'));
            } catch (\Exception) {
                throw OutlookException::unconfirmed(false, 'invalid_response');
            }
            $zone = config('leviosa.timezone');
            $item[$key] = ['dateTime' => $date->setTimezone($zone)->format('Y-m-d\TH:i:s'), 'timeZone' => $zone];
        }

        return $item;
    }

    private function rows(array $result): array
    {
        $rows = $result['data']['value'] ?? null;
        if (! is_array($rows) || ! array_is_list($rows) || array_filter($rows, fn ($row): bool => ! is_array($row))) {
            throw OutlookException::unconfirmed(false, 'invalid_response');
        }

        return $rows;
    }

    /** @return array{contentType:string,content:string,wasHtml:bool} */
    private function plainBody(array $body): array
    {
        $content = (string) ($body['content'] ?? '');
        $html = strtolower($body['contentType'] ?? '') === 'html';
        if ($html) {
            $content = preg_replace('~<(script|style|head)\b[^>]*>.*?</\1>~is', '', $content) ?? '';
            $content = preg_replace('~<br\b[^>]*>|</(?:div|li|p|tr|h[1-6])>~i', "\n", $content) ?? '';
            $content = html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return ['contentType' => 'text', 'content' => trim($content), 'wasHtml' => $html];
    }
}
