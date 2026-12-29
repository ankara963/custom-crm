<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;

final class OutlookGateway
{
    private const MAIL_FIELDS = 'id,subject,from,sender,toRecipients,receivedDateTime,sentDateTime,conversationId,isRead,isDraft,bodyPreview,hasAttachments,parentFolderId';

    private const FILE_FIELDS = ['$select' => 'id,name,size,contentType,isInline', '$top' => 30];

    private const EVENT_FIELDS = 'id,subject,start,end,location,isAllDay,isCancelled,isOrganizer,type,attendees';

    private const UTC = ['Prefer' => 'outlook.timezone="UTC"'];

    public function __construct(private readonly OutlookForwarder $forwarder) {}

    public function check(): void
    {
        $result = $this->forwarder->request('GET', '/me/messages', ['$top' => 1, '$select' => 'id']);
        $this->rows($result);
    }

    /** @return \Generator<int,array<string,mixed>> */
    public function historyMessages(string $folder, string $since): \Generator
    {
        $sent = $folder === 'sentitems';
        $date = $sent ? 'sentDateTime' : 'receivedDateTime';
        yield from $this->allRows('/me/mailFolders/'.$folder.'/messages', [
            '$select' => 'id,internetMessageId,conversationId,internetMessageHeaders,isDraft,'.$date.','.($sent ? 'toRecipients' : 'from'),
            '$filter' => $date.' ge '.$since,
            '$orderby' => $date.' asc',
            '$top' => 50,
        ]);
    }

    /** @return \Generator<int,array<string,mixed>> */
    private function allRows(string $path, array $query): \Generator
    {
        $cursor = null;
        $pages = [];
        do {
            $result = $this->forwarder->request('GET', $path, $query, cursor: $cursor);
            yield from $this->rows($result);
            $cursor = $result['cursor'];
            if ($cursor !== null) {
                // The same provider continuation is encrypted differently on each response.
                $page = hash('sha256', Crypt::decryptString($cursor));
                if (isset($pages[$page])) {
                    throw OutlookException::unconfirmed(false, 'invalid_response');
                }
                $pages[$page] = true;
            }
        } while ($cursor !== null);
    }

    private function describe(array $message): array
    {
        $identity = $this->forwarder->identity();
        $own = [$identity['from'], ...$identity['aliases']];
        $from = $this->addresses([[$message['from'] ?? $message['sender'] ?? null]])[0] ?? null;
        $direction = match (true) {
            (bool) ($message['isDraft'] ?? false) => 'draft',
            ! $from || ! $identity['from'] => 'unknown',
            in_array(ContactKeys::email($from), $own, true) => 'outbound',
            default => 'inbound',
        };
        $destinations = match ($direction) {
            'inbound' => empty($message['replyTo']) ? [$from] : $this->addresses([$message['replyTo']]),
            'outbound' => $this->addresses([$message['toRecipients'] ?? []]),
            default => [],
        };
        $external = [];
        foreach ($destinations ?? [] as $address) {
            $key = ContactKeys::email($address);
            if (! in_array($key, $own, true)) {
                $external[$key] = $address;
            }
        }
        $self = $direction === 'outbound' && $destinations && ! $external;
        $message['direction'] = $direction;
        $message['self'] = $self;
        $message['destinations'] = $self ? array_values(array_unique($destinations)) : array_values($external);
        $message['multiple_reply_to'] = $direction === 'inbound' && count($destinations ?? []) > 1;

        return $message;
    }

    /** Only an inbound message with a single, matching Graph Reply-To can be used for /reply. */
    public function latestInbound(array $sent, string $recipient): ?array
    {
        $conversation = $sent['conversationId'] ?? null;
        if (! is_string($conversation) || ! filled($conversation) || ($sent['self'] ?? false)) {
            return null;
        }
        $latest = null;
        $thread = $this->allRows('/me/messages', [
            '$select' => 'id,subject,from,replyTo,isDraft,conversationId,receivedDateTime,internetMessageId',
            '$filter' => "conversationId eq '".str_replace("'", "''", $conversation)."'",
            '$top' => 50,
        ]);
        foreach ($thread as $row) {
            if (($row['conversationId'] ?? null) !== $conversation || ! isset($row['id'],$row['receivedDateTime'])) {
                continue;
            }
            $item = $this->describe($row);
            if ($item['direction'] !== 'inbound' || $item['multiple_reply_to']
                || ContactKeys::email($item['destinations'][0] ?? null) !== ContactKeys::email($recipient)
                || ContactKeys::email($item['from']['emailAddress']['address'] ?? null) !== ContactKeys::email($recipient)) {
                continue;
            }
            if (! $latest || strtotime($item['receivedDateTime']) > strtotime($latest['receivedDateTime'])) {
                $latest = $item;
            }
        }

        return $latest;
    }

    /** @return array{addresses:?array,message:array} */
    public function messageRecipients(string $operation, string $id, bool $linked): array
    {
        $draft = $operation !== 'reply';
        $result = $this->forwarder->request('GET', '/me/messages/'.rawurlencode($id), [
            '$select' => $draft ? self::MAIL_FIELDS.',ccRecipients,bccRecipients,changeKey,body' : 'id,from,replyTo,isDraft,internetMessageId,conversationId,internetMessageHeaders,receivedDateTime',
        ]);
        $message = $result['data'];
        if (($message['id'] ?? null) !== $id || ($message['isDraft'] ?? false) !== $draft) {
            return ['addresses' => null, 'message' => []];
        }
        if ($linked && (! empty($message['ccRecipients']) || ! empty($message['bccRecipients']))) {
            return ['addresses' => null, 'message' => []];
        }
        if (! $draft) {
            // Respect the original sender's preference as well as any Reply-To destinations.
            return ['addresses' => $this->addresses([[$message['from'] ?? null], $message['replyTo'] ?? []]), 'message' => $this->describe($message)];
        }
        // An unlinked draft may replace its To list. Outlook keeps existing Cc and Bcc.
        $to = ! $linked && $operation === 'update-draft' ? [] : ($message['toRecipients'] ?? null);

        return ['addresses' => $this->addresses([$to, $message['ccRecipients'] ?? [], $message['bccRecipients'] ?? []]), 'message' => $this->withFiles($message)];
    }

    /** Sign the exact provider state the user saw. The forwarder does not relay If-Match. */
    private function withFiles(array $message): array
    {
        $files = [];
        if ($message['hasAttachments'] ?? false) {
            $items = $this->allRows('/me/messages/'.rawurlencode($message['id']).'/attachments', self::FILE_FIELDS);
            foreach ($items as $file) {
                if (! is_string($file['id'] ?? null) || ! is_string($file['name'] ?? null) || ! is_int($file['size'] ?? null)) {
                    throw OutlookException::unconfirmed(false, 'invalid_response');
                }
                $files[] = Arr::only($file, explode(',', self::FILE_FIELDS['$select']));
            }
        }
        if ($message['isDraft'] ?? false) {
            $message['sender_conflict'] = isset($message['from']) && ContactKeys::email($message['from']['emailAddress']['address'] ?? null) !== $this->forwarder->identity()['from'];
            $state = [$this->forwarder->accountKey(), $message['id'], $message['changeKey'] ?? null, $message['subject'] ?? null,
                $message['body'] ?? null, $message['from'] ?? null, $message['toRecipients'] ?? [], $message['ccRecipients'] ?? [],
                $message['bccRecipients'] ?? [], $files];
            $message['version'] = hash_hmac('sha256', json_encode($state, JSON_THROW_ON_ERROR), config('app.key'));
        }
        unset($message['changeKey']);
        $message['files'] = $files;

        return $message;
    }

    /** @return list<string>|null */
    public function meetingParticipants(string $id): ?array
    {
        $event = $this->forwarder->request('GET', '/me/events/'.rawurlencode($id), [
            '$select' => 'id,attendees,isOrganizer,organizer',
        ])['data'];
        if (($event['id'] ?? null) !== $id) {
            return null;
        }
        $groups = [$event['attendees'] ?? null];
        if (($event['isOrganizer'] ?? null) === false) {
            $groups[] = [$event['organizer'] ?? null];
        }

        return $this->addresses($groups);
    }

    /** @return list<string>|null */
    private function addresses(array $groups): ?array
    {
        $addresses = [];
        foreach ($groups as $recipients) {
            if (! is_array($recipients) || ! array_is_list($recipients)) {
                return null;
            }
            foreach ($recipients as $recipient) {
                $email = $recipient['emailAddress']['address'] ?? null;
                if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE)) {
                    return null;
                }
                $addresses[] = $email;
            }
        }

        return $addresses;
    }

    /** @return array{status:int,data:array,cursor:?string} */
    public function read(string $operation, array $fields): array
    {
        $message = '/me/messages/'.rawurlencode($fields['message_id'] ?? '');
        $folder = empty($fields['folder_id']) ? '/me' : '/me/mailFolders/'.rawurlencode($fields['folder_id']);
        $events = ['$select' => self::EVENT_FIELDS, '$top' => 25];
        [$path, $query, $headers] = match ($operation) {
            'folders' => ['/me/mailFolders', ['$select' => 'id,displayName,totalItemCount,unreadItemCount', '$top' => 50], []],
            'messages' => [$folder.'/messages', ['$select' => self::MAIL_FIELDS.',ccRecipients', '$top' => 20, '$orderby' => ($fields['folder_id'] ?? '') === 'sentitems' ? 'sentDateTime desc' : 'receivedDateTime desc'], []],
            'message' => [$message, ['$select' => self::MAIL_FIELDS.',replyTo,ccRecipients,bccRecipients,body,changeKey,internetMessageId,internetMessageHeaders'], []],
            'attachments' => [$message.'/attachments', self::FILE_FIELDS, []],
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
            if (($result['data']['id'] ?? null) !== ($fields['attachment_id'] ?? $fields['message_id'])) {
                throw OutlookException::unconfirmed(false, 'invalid_response');
            }
            $data = $result['data'];
            if ($operation === 'attachment') {
                if (! is_string($data['contentBytes'] ?? null) || ($data['@odata.type'] ?? '#microsoft.graph.fileAttachment') !== '#microsoft.graph.fileAttachment') {
                    throw new OutlookException(422, 'unsupported_attachment', 'Open this attachment in Outlook. Only files can be downloaded here.');
                }
                $result['data'] = Arr::only($data, ['id', 'name', 'contentBytes', 'size', 'contentType']);
            } else {
                $result['data'] = $this->withFiles($this->describe(Arr::only($data, explode(',', $query['$select']))));
                unset($result['data']['internetMessageHeaders']);
                foreach ((array) ($data['internetMessageHeaders'] ?? []) as $header) {
                    if (is_string($header['name'] ?? null) && strcasecmp($header['name'], 'x-leviosa-ref') === 0 && is_string($header['value'] ?? null)) {
                        $result['data']['correlation_key'] = hash_hmac('sha256', trim($header['value']), config('app.key'));
                        break;
                    }
                }
                $result['data']['body'] = $this->plainBody($data['body'] ?? []);
            }

            return $result;
        }

        $result['data'] = ['value' => array_map(function (array $row) use ($operation, $query): array {
            $item = Arr::only($row, explode(',', $query['$select']));
            if ($operation === 'calendar' || $operation === 'events') {
                return $this->localTimes($item);
            }

            return $operation === 'messages' ? $this->describe($item) : $item;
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
            'reply' => ['POST', $message.'/reply', ['comment' => $fields['comment']] + (isset($fields['marker'])
                ? ['message' => $this->trackingHeader($fields['marker'])] : [])],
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
        if ($operation === 'draft'
            && (! is_string($id) || ! preg_match('~^[A-Za-z0-9_+/=-]{1,1024}$~D', $id))) {
            throw OutlookException::unconfirmed(true, 'invalid_response');
        }
        $result['data'] = is_string($id) ? ['id' => $id] : null;

        return $result;
    }

    private function mail(array $fields): array
    {
        return [
            'subject' => $fields['subject'] ?? '',
            'body' => ['contentType' => 'Text', 'content' => $fields['body'] ?? ''],
            'toRecipients' => $this->recipients($fields['to']),
        ] + (isset($fields['marker']) ? $this->trackingHeader($fields['marker']) : []);
    }

    private function trackingHeader(string $marker): array
    {
        return ['internetMessageHeaders' => [['name' => 'x-leviosa-ref', 'value' => $marker]]];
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
