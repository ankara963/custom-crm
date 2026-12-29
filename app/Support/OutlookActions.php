<?php

namespace App\Support;

use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class OutlookActions
{
    public function __construct(
        private readonly OutlookGateway $gateway,
        private readonly OutlookHistory $history,
        private readonly OutlookForwarder $forwarder,
    ) {}

    /** @return array{status:int,data:?array,cursor:null,event_id?:int} */
    public function run(User $actor, string $operation, #[\SensitiveParameter] array $fields): array
    {
        $identity = [
            'actor_id' => $actor->id,
            'operation' => 'outlook',
            'request_key' => strtolower($fields['request_key']),
            'is_demo' => false,
        ];
        unset($fields['confirmed']);
        $fields['request_key'] = $identity['request_key'];
        ksort($fields);
        $fingerprint = hash_hmac('sha256', json_encode([$operation, $fields], JSON_THROW_ON_ERROR), config('app.key'));
        $receipts = DB::table('action_receipts')->where($identity);

        // Commit the unique claim before calling Outlook. A timeout or crash must never roll it back.
        $claimed = DB::table('action_receipts')->insertOrIgnore($identity + [
            'fingerprint' => $fingerprint,
            'result' => json_encode(['operation' => $operation, 'state' => 'pending'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        if (! $claimed) {
            $receipt = $receipts->first();
            if (! $receipt || ! hash_equals($receipt->fingerprint, $fingerprint)) {
                throw new OutlookException(409, 'key_conflict', 'This action was already used with different details. Review the current item.');
            }
            $saved = json_decode($receipt->result, true, flags: JSON_THROW_ON_ERROR);
            if ($saved['state'] !== 'accepted' || ($saved['account_key'] ?? null) !== $this->forwarder->accountKey()) {
                throw new OutlookException(409, 'unconfirmed', 'This request may already have reached Outlook. Check the shared mailbox or calendar before trying again.', true);
            }

            return json_decode(Crypt::decryptString($saved['result']), true, flags: JSON_THROW_ON_ERROR);
        }

        $event = null;
        try {
            if (isset($fields['from']) && ContactKeys::email($fields['from']) !== $this->forwarder->identity()['from']) {
                throw new OutlookException(409, 'sender_changed', 'Verify the shared mailbox address before composing again.');
            }
            $context = $fields['outreach'] ?? null;
            if ($context) {
                $context = $this->history->track($this->normalizeAssociation($context));
            } elseif (in_array($operation, ['update-draft', 'add-attachment', 'send-draft', 'move'], true)) {
                $context = $this->savedContext($fields['message_id']);
            }
            $context = $this->checkRecipients($operation, $fields, $context);
            if ($context && in_array($operation, ['send', 'draft', 'reply'], true)) {
                $fields['marker'] = $context['marker'];
            }
            if ($context && in_array($operation, ['send', 'send-draft', 'reply'], true)) {
                $event = $this->history->begin($context, $actor);
            }
            unset($fields['outreach']);
            $result = $this->gateway->write($operation, $fields);
            if ($event) {
                $result['event_id'] = $event;
                $this->history->finish($event, 'accepted', $result['data']['id'] ?? null);
            } elseif ($operation === 'move' && isset($result['data']['id'])) {
                $this->history->moved($fields['message_id'], $result['data']['id']);
            }
        } catch (OutlookException $error) {
            if (! $error->uncertain) {
                if ($event) {
                    $this->history->finish($event, 'failed');
                }
                $receipts->delete();
            }
            throw $error;
        }

        $guard = [];
        if ($context && isset($result['data']['id']) && in_array($operation, ['draft', 'move', 'update-draft'], true)) {
            $guard = [
                'draft_key' => $this->draftKey($result['data']['id']),
                'outreach' => Crypt::encryptString(json_encode($context, JSON_THROW_ON_ERROR)),
            ];
        }
        $receipts->update([
            'result' => json_encode([
                ...$guard,
                'account_key' => $this->forwarder->accountKey(),
                'operation' => $operation,
                'state' => 'accepted',
                'result' => Crypt::encryptString(json_encode($result, JSON_THROW_ON_ERROR)),
            ], JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);

        return $result;
    }

    private function normalizeAssociation(array $context): array
    {
        if (! isset($context['deal_id'])) {
            return $context;
        }
        $deal = Deal::with(['lead.contact', 'contact'])->find($context['deal_id']);
        if (! $deal || ! $deal->lead || ! $deal->contact || $deal->lead->contact_id !== $deal->contact_id) {
            throw $this->recipientChanged();
        }
        if (isset($context['lead_id'])) {
            if ((int) $context['lead_id'] !== $deal->lead_id) {
                throw $this->recipientChanged();
            }

            return $context;
        }
        if ((int) $context['contact_id'] !== $deal->contact_id || ! hash_equals(Outreach::for($deal->contact)['version'], $context['version'])) {
            throw $this->recipientChanged();
        }

        return ['deal_id' => $deal->id, 'lead_id' => $deal->lead_id, 'version' => Outreach::for($deal->lead)['version']];
    }

    /** Expose the reviewed CRM destination, never internal tracking or encrypted receipt fields. */
    public function describe(array $message): array
    {
        $message['outreach'] = null;
        $message['outreach_conflict'] = false;
        try {
            $context = $message['isDraft'] ?? false
                ? $this->savedContext($message['id']) : $this->history->linkedContext($message);
            if (! $context) {
                return $message;
            }
            $current = $this->currentOutreach($context);
            if ($message['isDraft'] ?? false) {
                if (count($message['toRecipients'] ?? []) !== 1 || ! empty($message['ccRecipients']) || ! empty($message['bccRecipients'])
                    || ContactKeys::email($message['toRecipients'][0]['emailAddress']['address'] ?? null) !== ContactKeys::email($current['email'])) {
                    $message['outreach_conflict'] = true;
                    $current['blocked'] = true;
                }
            } elseif (! in_array(ContactKeys::email($current['email']), array_map(ContactKeys::email(...), $message['destinations']), true)) {
                $message['outreach_conflict'] = true;

                return $message;
            }
            $message['outreach'] = $current;
        } catch (OutlookException) {
            $message['outreach'] = ['blocked' => true];
            $message['outreach_conflict'] = true;
        }

        return $message;
    }

    /** Resolve the selected external To without adding copied recipients or replying to the mailbox. */
    public function followUp(array $message, int $index): array
    {
        $recipient = $message['destinations'][$index] ?? null;
        if (! $recipient || $message['direction'] !== 'outbound') {
            throw $this->recipientChanged();
        }
        if (($message['outreach']['blocked'] ?? false) || SalesOutreach::blockedRecipient($recipient)) {
            throw $this->outreachBlocked();
        }
        $context = $message['outreach'];
        if ($context && ContactKeys::email($context['email']) !== ContactKeys::email($recipient)) {
            $context = null;
        }
        $reply = $this->gateway->latestInbound($message, $recipient);
        if ($reply) {
            $parent = $this->describe($reply)['outreach'];
            if (($parent['blocked'] ?? false) || ($parent['version'] ?? null) !== ($context['version'] ?? null)) {
                $reply = null;
            }
        }

        return [
            'recipient' => $recipient, 'operation' => $reply ? 'reply' : 'send', 'message_id' => $reply['id'] ?? null,
            'subject' => $reply['subject'] ?? $message['subject'] ?? '', 'outreach' => $context,
        ];
    }

    private function checkRecipients(string $operation, #[\SensitiveParameter] array $fields, ?array $context): ?array
    {
        $email = $context && $operation !== 'move' ? $this->currentEmail($context) : null;
        if ($email && isset($fields['to']) && array_map(ContactKeys::email(...), $fields['to']) !== [ContactKeys::email($email)]) {
            throw $this->recipientChanged();
        }
        if (! empty($fields['to']) && SalesOutreach::blockedRecipients($fields['to'])) {
            throw $this->outreachBlocked();
        }

        // Replies, shared drafts and meeting updates can reach people absent from the submitted form.
        if (in_array($operation, ['update-event', 'delete-event'], true)) {
            $recipients = $this->gateway->meetingParticipants($fields['event_id']);
        } elseif (in_array($operation, ['reply', 'update-draft', 'add-attachment', 'send-draft'], true)) {
            $details = $this->gateway->messageRecipients($operation, $fields['message_id'], $operation !== 'reply' && $email !== null);
            $recipients = $details['addresses'];
            if ($email && $operation !== 'reply' && (! $recipients || array_map(ContactKeys::email(...), $recipients) !== [ContactKeys::email($email)] || $this->currentEmail($context) !== $email)) {
                throw $this->recipientChanged();
            }
        } else {
            return $context;
        }

        if ($recipients === null || (! $recipients && in_array($operation, ['reply', 'send-draft'], true))) {
            throw new OutlookException(409, 'recipient_unverified', 'Could not verify the recipients. Refresh the Outlook item and review its addresses.');
        }
        if (SalesOutreach::blockedRecipients($recipients)) {
            throw $this->outreachBlocked();
        }
        if ($operation === 'reply') {
            $message = $details['message'];
            $recipient = ContactKeys::email($fields['to'][0]);
            if ($message['direction'] !== 'inbound' || $message['multiple_reply_to']
                || ContactKeys::email($message['destinations'][0] ?? null) !== $recipient) {
                throw new OutlookException(409, 'recipient_unverified', 'This message cannot be replied to at the reviewed address. Reopen the message and choose a recipient.');
            }
            $actual = $this->history->replyContext($message);
            if ($actual && ContactKeys::email($this->currentEmail($actual)) !== $recipient) {
                $actual = null;
            }
            if (($actual['version'] ?? null) !== ($context['version'] ?? null)) {
                throw $this->recipientChanged();
            }
            $context = $actual;
        } elseif (in_array($operation, ['send-draft', 'update-draft', 'add-attachment'], true)) {
            $draft = $details['message'];
            if (! hash_equals($draft['version'], $fields['version'])) {
                throw new OutlookException(409, 'draft_changed', 'This shared draft changed. Reload it and review the latest content.');
            }
            if ($draft['sender_conflict']) {
                throw new OutlookException(409, 'sender_changed', 'Check the From address on this draft in Outlook before continuing.');
            }
            if ($operation === 'send-draft') {
                if (($draft['hasAttachments'] ?? false) && ! $draft['files']) {
                    throw new OutlookException(409, 'draft_changed', 'The attachment list could not be verified. Check the draft in Outlook.');
                }
                $content = ($draft['subject'] ?? '')."\n".($draft['body']['content'] ?? '');
                if (str_contains($content, '{{') || str_contains($content, '}}')) {
                    throw new OutlookException(422, 'unresolved_template', 'Resolve the remaining template fields before sending.');
                }
            }
        }

        return $context;
    }

    private function draftKey(string $id): string
    {
        return hash_hmac('sha256', $id, config('app.key'));
    }

    /** The durable receipt links a draft even after the browser or CRM session changes. */
    private function savedContext(string $id): ?array
    {
        $encrypted = DB::table('action_receipts')->where('is_demo', false)->where('operation', 'outlook')
            ->where(fn (Builder $claims) => $claims->where('result->account_key', $this->forwarder->accountKey())
                ->orWhereNull('result->account_key'))
            ->where('result->draft_key', $this->draftKey($id))->latest('id')->value('result->outreach');

        return $encrypted ? json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR) : null;
    }

    /** @param array{version:string,lead_id?:int,contact_id?:int,generation:string} $context */
    private function currentEmail(array $context): string
    {
        return $this->currentOutreach($context)['email'];
    }

    public function currentOutreach(array $context): array
    {
        $record = isset($context['lead_id'])
            ? Lead::with(Outreach::CONTACT)->find($context['lead_id'])
            : Contact::find($context['contact_id']);
        $current = $record ? Outreach::for($record) : null;
        if (($current['blocked'] ?? false) || ($record instanceof Lead && $record->parked_at)) {
            throw $this->outreachBlocked();
        }
        if (! $current || ! $current['email'] || ! hash_equals($current['version'], $context['version'])
            || ! $this->history->currentScope($context)) {
            throw $this->recipientChanged();
        }

        $deal = $record instanceof Lead ? $record->deal : null;
        if (($deal && $deal->contact_id !== $record->contact_id)
            || (isset($context['deal_id']) && (int) $context['deal_id'] !== $deal?->id)) {
            throw $this->recipientChanged();
        }

        return $current + ['deal_id' => $deal?->id, 'service' => $record instanceof Lead ? $record->service?->name : null,
            'quote_number' => $deal?->currentQuote ? '#'.$deal->id.' v'.$deal->currentQuote->version : null];
    }

    private function outreachBlocked(): OutlookException
    {
        return new OutlookException(409, 'outreach_blocked', 'Outreach is restricted for this record or a recipient. Nothing was sent or saved.');
    }

    private function recipientChanged(): OutlookException
    {
        return new OutlookException(409, 'recipient_changed', 'The CRM recipient changed. Review the current contact details and reopen the composer from the record.');
    }
}
