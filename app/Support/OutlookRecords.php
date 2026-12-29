<?php

namespace App\Support;

use App\Models\Contact;
use App\Models\Deal;
use App\Models\DemoState;
use App\Models\Lead;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class OutlookRecords
{
    private const TARGET = ['lead_id', 'contact_id', 'deal_id'];

    private const DETAILS = ['contact', 'owner', 'service', 'nextTask', 'deal.currentQuote'];

    public function __construct(private OutlookHistory $history) {}

    /** @return list<array<string,mixed>> */
    public function search(array $fields): array
    {
        $contacts = Contact::with('owner');
        $leads = Lead::with(self::DETAILS);
        if (isset($fields['contact_id'])) {
            $contacts->whereKey($fields['contact_id']);
            $leads->where('contact_id', $fields['contact_id']);
        } elseif (isset($fields['emails'])) {
            $contacts->whereIn('normalized_email', $fields['emails']);
            $leads->whereNull('contact_id')->whereIn('normalized_email', $fields['emails'])
                ->orWhereHas('contact', fn (Builder $query) => $query->whereIn('normalized_email', $fields['emails']));
        } else {
            $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $fields['query']).'%';
            $match = fn (Builder $query) => $query->whereLike('name', $term)->orWhereLike('email', $term);
            $contacts->where($match);
            $leads->where($match)->orWhereHas('contact', $match)->orWhereHas('deal', fn (Builder $query) => $query->whereLike('name', $term));
        }

        $records = $contacts->orderBy('id')->limit(20)->get()->toBase()
            ->concat($leads->orderBy('id')->limit(isset($fields['contact_id']) ? 100 : 30)->get());

        return $records->map($this->describe(...))->all();
    }

    public function describe(Contact|Lead $record): array
    {
        $lead = $record instanceof Lead ? $record : null;
        $job = $lead?->deal;
        $task = $lead?->nextTask;
        $outreach = Outreach::for($record);
        if ($lead?->parked_at) {
            $outreach['blocked'] = true;
        }

        return $outreach + [
            'deal_id' => $job?->id,
            'label' => $job ? $job->name.' · #'.$job->id : ($lead ? 'Lead #'.$lead->id : 'Contact only'),
            'url' => $job ? '/deals/'.$job->id : ($lead ? '/leads/'.$lead->id : '/contacts/'.$record->id),
            'owner' => $record->owner?->name,
            'stage' => $lead?->stage,
            'parked_at' => $lead?->parked_at,
            'owner_id' => $record->owner_id,
            'service' => $lead?->service?->name,
            'quote_number' => $job?->currentQuote ? '#'.$job->id.' v'.$job->currentQuote->version : null,
            'next' => $task ? ['subject' => $task->subject, 'due_at' => $task->due_at?->toISOString(), 'assignee_id' => $task->assignee_id] : null,
        ];
    }

    private function target(?int $lead, ?int $contact): ?array
    {
        $record = $lead ? Lead::with(self::DETAILS)->findOrFail($lead) : ($contact ? Contact::with('owner')->findOrFail($contact) : null);
        if (! $record) {
            return null;
        }
        if ($lead && $record->deal && $record->deal->contact_id !== $record->contact_id) {
            throw $this->stale();
        }

        return $this->describe($record);
    }

    /** @param list<string> $ids */
    public function classify(array $ids): array
    {
        $keys = array_map($this->history->digest(...), $ids);
        $events = $this->history->events()->whereIn('graph_key', $keys)->get()->keyBy('graph_key');
        $open = Deal::whereKey($events->pluck('deal_id')->filter()->all())->whereHas('lead', fn (Builder $query) => $query
            ->whereIn('stage', ['New lead', 'Pending'])->whereNull('parked_at')->where(SalesOutreach::allowed(...)))->pluck('id');

        return array_map(function (string $key) use ($events, $open): string {
            $item = $events->get($key);

            return match (true) {
                ! $item => 'unlinked',
                $item->deal_id !== null => $open->contains($item->deal_id) ? 'open' : 'other',
                $item->lead_id !== null => 'lead',
                default => 'contact',
            };
        }, $keys);
    }

    private function stale(): OutlookException
    {
        return new OutlookException(409, 'link_changed', 'This message or record has changed. Refresh CRM details before linking.');
    }

    private function existing(array $message): ?stdClass
    {
        $keys = array_filter([
            'graph_key' => $this->history->digest($message['id']),
            'message_key' => $this->history->digest($message['internetMessageId'] ?? null),
            'correlation_key' => $message['direction'] === 'outbound' ? ($message['correlation_key'] ?? null) : null,
        ]);
        $found = DB::table('outlook_events')->where($this->history->scope())->where(function ($query) use ($keys): void {
            foreach ($keys as $column => $value) {
                $query->orWhere($column, $value);
            }
        })->limit(2)->get();
        $row = $found->first();
        if ($row && ($found->count() > 1 || $row->direction !== $message['direction']
            || ! $this->history->matchesPeer($row, $message)
            || ($row->message_key && isset($keys['message_key']) && $row->message_key !== $keys['message_key']))) {
            throw $this->stale();
        }

        return $row;
    }

    private function revision(?stdClass $row, array $message, array $peers): string
    {
        return $this->history->digest(json_encode([$this->history->scope(), $message['id'], $message['direction'], $peers,
            $row?->id, $row?->lead_id, $row?->contact_id, $row?->updated_at,
            $row ? DB::table('outlook_link_history')->where('event_id', $row->id)->max('id') : null], JSON_THROW_ON_ERROR));
    }

    public function details(array $message, array $fields, User $actor, bool $write): array
    {
        $direction = $message['direction'] ?? null;
        if (($message['id'] ?? null) !== $fields['message_id'] || ! in_array($direction, ['inbound', 'outbound'], true) || ($message['isDraft'] ?? false)) {
            throw new OutlookException(422, 'unavailable', 'Only received and sent messages with a verified direction can be linked.');
        }
        $addresses = $direction === 'inbound' ? [$message['from']['emailAddress']['address'] ?? null] : ($message['destinations'] ?? []);
        $peers = array_values(array_unique(array_filter(array_map(ContactKeys::email(...), $addresses))));
        if (! $peers) {
            throw new OutlookException(422, 'unavailable', 'There is no identifiable customer address on this message.');
        }
        if ($write) {
            try {
                DB::transaction(function () use ($message, $fields, $actor, $peers): void {
                    $state = DemoState::query()->lockForUpdate()->sole();
                    $row = $this->existing($message);
                    if ($state->generation !== $this->history->scope()['generation'] || ! hash_equals($this->revision($row, $message, $peers), $fields['revision'])) {
                        throw $this->stale();
                    }
                    $this->associate($row, $message, $fields, $actor, $peers);
                });
            } catch (UniqueConstraintViolationException) {
                throw $this->stale();
            }
        }
        $row = $this->existing($message);
        $linked = $this->target($row?->lead_id, $row?->contact_id);
        if ($linked && $row->contact_id && $linked['contact_id'] !== $row->contact_id) {
            throw $this->stale();
        }
        $blocked = SalesOutreach::blockedRecipients($peers) || ($linked['blocked'] ?? false);

        return [
            'linked' => $linked, 'revision' => $this->revision($row, $message, $peers),
            'matches' => $this->search(['emails' => $peers]), 'blocked' => $blocked,
            'addresses' => $peers, 'outcome' => $row?->outcome,
        ];
    }

    private function associate(?stdClass $row, array $message, array $fields, User $actor, array $peers): void
    {
        $now = now()->utc();
        $previous = Arr::only((array) $row, self::TARGET);
        $destination = array_fill_keys(self::TARGET, null);
        if ($fields['unlink'] ?? false) {
            if (! $row || ! array_filter($previous)) {
                throw $this->stale();
            }
            $values = $destination;
        } else {
            $target = $this->target($fields['lead_id'] ?? null, $fields['contact_id'] ?? null);
            if (! $target || ! hash_equals($target['version'], $fields['version'])) {
                throw $this->stale();
            }
            $address = ContactKeys::email($target['email']);
            if (! in_array($address, $peers, true)) {
                if (count($peers) !== 1 || empty($fields['confirm_other_address'])) {
                    throw new OutlookException(422, 'different_address', 'Review the different address before linking to this record.');
                }
                $address = $peers[0];
            }
            $destination = Arr::only($target, self::TARGET);
            $values = $destination + ['peer_key' => $this->history->digest($address), 'customer_name' => Crypt::encryptString($target['name'])];
        }
        if ($previous == $destination) {
            return;
        }
        $outbound = $message['direction'] === 'outbound';
        $date = $message[$outbound ? 'sentDateTime' : 'receivedDateTime'] ?? null;
        if (! is_string($date)) {
            throw $this->stale();
        }
        $values += [
            'updated_at' => $now, 'graph_key' => $this->history->digest($message['id']),
            'reply_ref' => Crypt::encryptString($message['id']),
            'message_key' => $this->history->digest($message['internetMessageId'] ?? null) ?? $row?->message_key,
            'conversation_key' => $this->history->digest($message['conversationId'] ?? null) ?? $row?->conversation_key,
            'occurred_at' => CarbonImmutable::parse($date)->utc(), 'outcome' => $outbound ? 'sent' : 'received',
        ];
        if ($row) {
            $event = $row->id;
            DB::table('outlook_events')->where('id', $event)->update($values);
            DB::table('outlook_reminders')->where('event_id', $event)->update(['dismissed_at' => $now]);
        } else {
            $event = DB::table('outlook_events')->insertGetId($values + $this->history->scope() + [
                'actor_id' => $actor->id, 'direction' => $message['direction'], 'created_at' => $now,
            ]);
        }
        DB::table('outlook_link_history')->insert([
            'event_id' => $event, 'actor_id' => $actor->id, 'previous' => json_encode($previous, JSON_THROW_ON_ERROR),
            'current' => json_encode($destination, JSON_THROW_ON_ERROR), 'created_at' => $now,
        ]);
    }
}
