<?php

namespace App\Support;

use App\Models\Contact;
use App\Models\DemoState;
use App\Models\Lead;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

/** Live mailbox metadata stays outside the demo tables and the rehearsal clock. */
final class OutlookHistory
{
    private ?string $generation = null;

    public function __construct(private readonly OutlookForwarder $forwarder) {}

    public function scope(): array
    {
        return [
            'account_key' => $this->forwarder->accountKey(),
            'generation' => $this->generation ??= DemoState::sole()->generation,
        ];
    }

    public function events(): Builder
    {
        return DB::table('outlook_events')->where($this->scope())
            ->where(fn (Builder $records) => $records->whereNotNull('lead_id')->orWhereNotNull('contact_id'));
    }

    public function digest(mixed $id): ?string
    {
        return is_string($id) && filled($id) ? hash_hmac('sha256', trim($id), config('app.key')) : null;
    }

    private function recordEvents(Lead|Contact $record): Builder
    {
        $query = $this->events();
        if ($record instanceof Lead) {
            $query->where('lead_id', $record->id)
                ->where(fn (Builder $rows) => $rows->whereNull('contact_id')->orWhere('contact_id', $record->contact_id));
        } else {
            $query->where(fn (Builder $rows) => $rows->where('contact_id', $record->id)
                ->orWhere(fn (Builder $old) => $old->whereNull('contact_id')->whereIn('lead_id', $record->leads()->select('id'))));
        }

        return $query;
    }

    public function eventMessage(int $eventId, Lead|Contact $record): string
    {
        $reference = $this->recordEvents($record)->where('id', $eventId)->value('reply_ref');
        abort_unless($reference, 404);

        return Crypt::decryptString($reference);
    }

    /** @return list<array<string,mixed>> */
    public static function forRecord(Lead|Contact $record): array
    {
        if (! auth()->user()?->can('admin')) {
            return [];
        }
        $events = app(self::class)->recordEvents($record)->latest('occurred_at')->latest('id')->get();
        if ($events->isEmpty()) {
            return [];
        }
        $linkers = DB::table('outlook_link_history')
            ->whereIn('id', DB::table('outlook_link_history')->selectRaw('MAX(id)')->whereIn('event_id', $events->pluck('id'))->groupBy('event_id'))
            ->pluck('actor_id', 'event_id');
        $names = User::whereKey($events->pluck('actor_id')->concat($linkers)->unique())->pluck('name', 'id');

        return $events->map(function (stdClass $row) use ($names, $linkers): array {
            $customer = Crypt::decryptString($row->customer_name);
            $staff = $names->get($row->actor_id, 'Former employee');
            $inbound = $row->direction === 'inbound';
            $recorder = $linkers->has($row->id)
                ? $names->get($linkers->get($row->id), 'Former employee')
                : ($inbound ? 'Automatic sync' : $staff);

            return [
                'id' => 'outlook-'.$row->id, 'previewable' => (bool) $row->reply_ref, 'source_type' => 'outlook', 'source_id' => $row->id, 'type' => 'email',
                'lead_id' => $row->lead_id, 'contact_id' => $row->contact_id, 'deal_id' => $row->deal_id,
                'actor_id' => $row->actor_id, 'actor' => ['id' => $row->actor_id, 'name' => $staff],
                'occurred_at' => CarbonImmutable::parse($row->occurred_at, 'UTC')->toISOString(),
                'created_at' => CarbonImmutable::parse($row->created_at, 'UTC')->toISOString(),
                'changes' => [
                    'Origin' => 'Outlook', 'Direction' => $row->direction, 'Participant' => $staff,
                    'Sender' => $inbound ? $customer : 'Shared Outlook mailbox',
                    'Recipient' => $inbound ? 'Shared Outlook mailbox' : $customer,
                    'Outcome' => ucfirst($row->outcome), 'Recorder' => $recorder,
                ],
            ];
        })->all();
    }

    public function track(array $context): array
    {
        return $context + $this->scope() + ['marker' => (string) Str::uuid()];
    }

    public function currentScope(array $context): bool
    {
        $scope = $this->scope();

        return $context['generation'] === $scope['generation']
            && ($context['account_key'] ?? $scope['account_key']) === $scope['account_key'];
    }

    /** Reserve one event before dispatch. A connection loss must leave an unknown outcome. */
    public function begin(array $context, User $actor): int
    {
        $context = $this->track($context);
        $lead = isset($context['lead_id']) ? Lead::find($context['lead_id']) : null;
        $contact = $lead ? $lead->contact : Contact::find($context['contact_id'] ?? null);
        $customer = $lead ?? $contact;
        if (! $customer || ! $this->currentScope($context)) {
            throw $this->changed();
        }
        $outreach = Outreach::for($customer);
        if (! $outreach['email'] || $outreach['blocked'] || $lead?->parked_at || ! hash_equals($context['version'], $outreach['version'])) {
            throw $this->changed();
        }
        if ($lead?->deal && $lead->deal->contact_id !== $contact?->id) {
            throw $this->changed();
        }
        $key = $this->digest($context['marker']);
        $now = now()->utc();
        $entry = [
            'actor_id' => $actor->id, 'lead_id' => $lead?->id, 'deal_id' => $lead?->deal?->id,
            'contact_id' => $contact?->id, 'peer_key' => $this->digest(ContactKeys::email($outreach['email'])),
            'customer_name' => Crypt::encryptString($outreach['name'] ?? 'Customer'),
            'direction' => 'outbound', 'outcome' => 'unknown', 'correlation_key' => $key,
            'occurred_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ];
        if (! DB::table('outlook_events')->insertOrIgnore($entry + $this->scope())) {
            throw new OutlookException(409, 'unconfirmed', 'This draft may already have been submitted. Check the shared mailbox before trying again.', true);
        }

        return $this->events()->where('correlation_key', $key)->sole()->id;
    }

    public function finish(int $id, string $outcome, ?string $messageId = null): void
    {
        $this->events()->where('id', $id)->where('outcome', 'unknown')->update([
            'outcome' => $outcome, 'graph_key' => $this->digest($messageId), 'updated_at' => now()->utc(),
        ] + ($outcome === 'failed' ? ['correlation_key' => null] : []));
    }

    public function moved(string $oldId, string $newId): void
    {
        $this->events()->where('graph_key', $this->digest($oldId))->update([
            'graph_key' => $this->digest($newId), 'reply_ref' => Crypt::encryptString($newId), 'updated_at' => now()->utc(),
        ]);
    }

    private function changed(): OutlookException
    {
        return new OutlookException(409, 'recipient_changed', 'The CRM recipient changed. Review the current contact details and reopen the composer from the record.');
    }

    /** Re-resolve the original customer. Never redirect a reply to a different address or customer. */
    private function contextFor(stdClass $event): array
    {
        $record = $event->lead_id ? Lead::find($event->lead_id) : Contact::find($event->contact_id);
        $current = $record ? Outreach::for($record) : null;
        if (! $current || ! $current['email'] || ($event->contact_id && $current['contact_id'] !== $event->contact_id)
            || $this->digest(ContactKeys::email($current['email'])) !== $event->peer_key) {
            throw $this->changed();
        }
        if ($current['blocked'] || ($record instanceof Lead && $record->parked_at) || SalesOutreach::blockedRecipient($current['email'])) {
            throw new OutlookException(409, 'outreach_blocked', 'Outreach is restricted for this customer.');
        }

        return $this->track([
            $event->lead_id ? 'lead_id' : 'contact_id' => $record->id, 'version' => $current['version'],
            'parent_id' => $event->id,
        ]);
    }

    public function replyTarget(int $eventId): string
    {
        $event = $this->events()->where('direction', 'inbound')->where('id', $eventId)->first();
        abort_unless($event, 404);
        $this->contextFor($event);

        return Crypt::decryptString($event->reply_ref);
    }

    /** A reused Internet Message ID alone must not associate a different sender with a customer. */
    public function matchesPeer(stdClass $event, array $message): bool
    {
        $addresses = $event->direction === 'inbound'
            ? [$message['from']['emailAddress']['address'] ?? null]
            : ($message['destinations'] ?? []);
        foreach ($addresses as $address) {
            if ($event->peer_key && $event->peer_key === $this->digest(ContactKeys::email($address))) {
                return true;
            }
        }

        return false;
    }

    /** Look up the association without writing an event just because the reader opened. */
    public function linkedContext(array $message): ?array
    {
        $graph = $this->digest($message['id'] ?? null);
        $key = $this->digest($message['internetMessageId'] ?? null);
        $marker = $message['direction'] === 'outbound' ? ($message['correlation_key'] ?? null) : null;
        if (! $graph && ! $key && ! $marker) {
            return null;
        }
        $events = $this->events()->where(function (Builder $query) use ($graph, $key, $marker): void {
            if ($marker) {
                $query->where('correlation_key', $marker);
            }
            if ($graph) {
                $query->orWhere('graph_key', $graph);
            }
            if ($key) {
                $query->orWhere('message_key', $key);
            }
        })->limit(2)->get();
        if ($events->isEmpty()) {
            return null;
        }
        $event = $events->first();
        if ($events->count() !== 1 || $event->direction !== $message['direction'] || ! $this->matchesPeer($event, $message)
            || ($marker && $marker !== $event->correlation_key) || ($key && $event->message_key && $key !== $event->message_key)) {
            throw $this->changed();
        }

        return $this->contextFor($event);
    }

    public function replyContext(array $message): ?array
    {
        $key = $this->digest($message['internetMessageId'] ?? null);
        $graph = $this->digest($message['id'] ?? null);
        if ($graph) {
            $known = $this->events()->where('direction', 'inbound')->where('graph_key', $graph)->first();
            if ($known) {
                if (($key && $key !== $known->message_key) || ! $this->matchesPeer($known, $message)) {
                    throw $this->changed();
                }

                return $this->contextFor($known);
            }
        }
        if (! $key) {
            return null;
        }
        $this->receive($message);
        $event = $this->events()->where('direction', 'inbound')->where('message_key', $key)->first();
        if ($event && ! $this->matchesPeer($event, $message)) {
            throw $this->changed();
        }

        return $event ? $this->contextFor($event) : null;
    }

    /** @return array{last_success:?string,failed:bool} */
    public function syncState(): array
    {
        return Cache::get('outlook-state:'.implode(':', $this->scope()), ['last_success' => null, 'failed' => false]);
    }

    public function sync(OutlookGateway $gateway): array
    {
        $key = 'outlook-state:'.implode(':', $this->scope());
        try {
            $counts = $this->reconcile($gateway);
        } catch (\Throwable $error) {
            Cache::forever($key, ['failed' => true] + $this->syncState());
            throw $error;
        }
        $state = ['last_success' => now()->utc()->toISOString(), 'failed' => false];
        Cache::forever($key, $state);

        return $counts + ['sync' => $state];
    }

    /** @return array{sent:int,received:int} */
    private function reconcile(OutlookGateway $gateway): array
    {
        $counts = ['sent' => 0, 'received' => 0];
        $since = $this->events()->where('direction', 'outbound')->where('outcome', '!=', 'failed')->min('created_at');
        if (! $since) {
            return $counts;
        }
        // Overlap recent reads and replay from the first live event once a day for late mailbox evidence.
        $checkpoint = 'outlook-sync:'.implode(':', $this->scope());
        $run = CarbonImmutable::now('UTC');
        $start = Cache::get($checkpoint) ?? CarbonImmutable::parse($since, 'UTC')->subMinutes(5)->toIso8601ZuluString();
        foreach ($gateway->historyMessages('sentitems', $start) as $message) {
            $counts['sent'] += (int) $this->sent($message);
        }
        foreach ($gateway->historyMessages('inbox', $start) as $message) {
            $counts['received'] += (int) $this->receive($message);
        }
        Cache::put($checkpoint, $run->subHour()->toIso8601ZuluString(), $run->endOfDay());

        return $counts;
    }

    private function header(array $message, string $name): ?string
    {
        foreach ((array) ($message['internetMessageHeaders'] ?? []) as $header) {
            if (is_string($header['name'] ?? null) && strcasecmp($header['name'], $name) === 0 && is_string($header['value'] ?? null)) {
                return trim($header['value']);
            }
        }

        return null;
    }

    private function sent(array $message): bool
    {
        $marker = $this->digest($this->header($message, 'x-leviosa-ref'));
        $graph = $this->digest($message['id'] ?? null);
        $key = $this->digest($message['internetMessageId'] ?? null);
        $to = $message['toRecipients'] ?? [];
        $address = $to[0]['emailAddress']['address'] ?? null;
        $when = $this->timestamp($message['sentDateTime'] ?? null);
        if ((! $marker && ! $graph) || ! $key || ! is_string($address) || ! $when
            || ! is_array($to) || count($to) !== 1 || ($message['isDraft'] ?? false)) {
            return false;
        }

        $matches = $this->events()->where(function (Builder $query) use ($marker, $graph): void {
            if ($marker) {
                $query->where('correlation_key', $marker);
            }
            if ($graph) {
                $query->orWhere('graph_key', $graph);
            }
        })->limit(2)->get();
        $candidate = $matches->first();
        if ($matches->count() !== 1 || $candidate->direction !== 'outbound' || $candidate->outcome === 'sent'
            || ($marker && $candidate->correlation_key !== $marker)
            || $candidate->peer_key !== $this->digest(ContactKeys::email($address))) {
            return false;
        }

        try {
            return (bool) $this->events()->where('id', $candidate->id)->whereIn('outcome', ['unknown', 'accepted'])
                ->update(['message_key' => $key, 'graph_key' => $graph, 'conversation_key' => $this->digest($message['conversationId'] ?? null),
                    'outcome' => 'sent', 'occurred_at' => $when, 'reply_ref' => $graph ? Crypt::encryptString($message['id']) : null, 'updated_at' => now()->utc()]);
        } catch (UniqueConstraintViolationException) {
            // Another event already owns this Internet Message ID. Keep scanning the mailbox.
            return false;
        }
    }

    private function receive(array $message): bool
    {
        $key = $this->digest($message['internetMessageId'] ?? null);
        $sender = $message['from']['emailAddress']['address'] ?? null;
        $when = $this->timestamp($message['receivedDateTime'] ?? null);
        $id = $message['id'] ?? null;
        if (! is_string($sender) || ! $key || ! $when || ! is_string($id) || ! preg_match('~^[A-Za-z0-9_+/=-]{1,1024}$~D', $id)
            || ($message['isDraft'] ?? false)) {
            return false;
        }
        $reply = $this->digest($this->header($message, 'In-Reply-To'));
        $conversation = $this->digest($message['conversationId'] ?? null);
        if (! $reply && ! $conversation) {
            return false;
        }
        $graph = $this->digest($id);
        if ($this->events()->where('graph_key', $graph)->exists()) {
            return false;
        }
        $sources = $this->events()->whereIn('outcome', $reply ? ['sent', 'received'] : ['sent'])
            ->where('peer_key', $this->digest(ContactKeys::email($sender)))
            ->where($reply ? 'message_key' : 'conversation_key', $reply ?: $conversation)
            ->where('occurred_at', '<=', $when)
            ->get()->unique(fn (stdClass $row) => [$row->lead_id, $row->contact_id, $row->deal_id, $row->actor_id]);
        if ($sources->count() !== 1) {
            return false;
        }
        $parent = $sources->first();
        $now = now()->utc();

        return (bool) DB::table('outlook_events')->insertOrIgnore($this->scope() + [
            'lead_id' => $parent->lead_id, 'deal_id' => $parent->deal_id, 'contact_id' => $parent->contact_id,
            'actor_id' => $parent->actor_id, 'customer_name' => $parent->customer_name, 'peer_key' => $parent->peer_key,
            'direction' => 'inbound', 'outcome' => 'received', 'occurred_at' => $when, 'message_key' => $key,
            'conversation_key' => $conversation ?? $parent->conversation_key, 'graph_key' => $graph, 'reply_ref' => Crypt::encryptString($id),
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function timestamp(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d\d-\d\dT/', $value)) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (\Exception) {
            return null;
        }
    }
}
