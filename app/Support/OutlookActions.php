<?php

namespace App\Support;

use App\Models\Contact;
use App\Models\DemoState;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class OutlookActions
{
    public function __construct(private readonly OutlookGateway $gateway) {}

    /** @return array{status:int,data:?array,cursor:null} */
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
            if ($saved['state'] !== 'accepted') {
                throw new OutlookException(409, 'unconfirmed', 'This request may already have reached Outlook. Check the shared mailbox or calendar before trying again.', true);
            }

            return json_decode(Crypt::decryptString($saved['result']), true, flags: JSON_THROW_ON_ERROR);
        }

        try {
            $context = $fields['outreach'] ?? null;
            if ($context) {
                $context['generation'] = DemoState::sole()->generation;
            } elseif (in_array($operation, ['update-draft', 'send-draft', 'move'], true)) {
                $context = $this->savedContext($fields['message_id']);
            }
            if ($context && $operation !== 'move') {
                $email = $this->currentEmail($context);
                $recipients = $operation === 'send-draft' ? $this->gateway->draftRecipients($fields['message_id']) : $fields['to'];
                if ($recipients !== [$email] || ($operation === 'send-draft' && $this->currentEmail($context) !== $email)) {
                    throw $this->recipientChanged();
                }
            }
            unset($fields['outreach']);
            $result = $this->gateway->write($operation, $fields);
        } catch (OutlookException $error) {
            if (! $error->uncertain) {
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
                'operation' => $operation,
                'state' => 'accepted',
                'result' => Crypt::encryptString(json_encode($result, JSON_THROW_ON_ERROR)),
            ], JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);

        return $result;
    }

    private function draftKey(string $id): string
    {
        return hash_hmac('sha256', $id, config('app.key'));
    }

    /** The durable receipt links a draft even after the browser or CRM session changes. */
    private function savedContext(string $id): ?array
    {
        $encrypted = DB::table('action_receipts')->where('is_demo', false)->where('operation', 'outlook')
            ->where('result->draft_key', $this->draftKey($id))->latest('id')->value('result->outreach');

        return $encrypted ? json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR) : null;
    }

    /** @param array{version:string,lead_id?:int,contact_id?:int,generation:string} $context */
    private function currentEmail(array $context): string
    {
        $record = isset($context['lead_id'])
            ? Lead::with(Outreach::CONTACT)->find($context['lead_id'])
            : Contact::find($context['contact_id']);
        $current = $record ? Outreach::for($record) : null;
        if (! $current || ! $current['email'] || ! hash_equals($current['version'], $context['version'])
            || $context['generation'] !== DemoState::sole()->generation) {
            throw $this->recipientChanged();
        }

        return $current['email'];
    }

    private function recipientChanged(): OutlookException
    {
        return new OutlookException(409, 'recipient_changed', 'The CRM recipient changed. Review the current contact details and reopen the composer from the record.');
    }
}
