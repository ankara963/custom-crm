<?php

namespace App\Http\Controllers;

use App\Http\Requests\OutlookRequest;
use App\Models\Contact;
use App\Models\DemoState;
use App\Models\Lead;
use App\Support\OutlookActions;
use App\Support\OutlookException;
use App\Support\OutlookForwarder;
use App\Support\OutlookGateway;
use App\Support\OutlookHistory;
use App\Support\OutlookRecords;
use App\Support\Outreach;
use App\Support\SalesOutreach;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class OutlookController extends Controller
{
    private const PRIVATE_HEADERS = ['Cache-Control' => 'private, no-store'];

    public function index(Request $request, OutlookHistory $history, OutlookRecords $records): Response
    {
        $options = $request->validate([
            'lead' => ['nullable', 'integer', 'min:1', 'prohibits:contact'],
            'contact' => ['nullable', 'integer', 'min:1'],
            'reply' => ['nullable', 'integer', 'min:1', 'prohibits:lead,contact,tab'],
            'tab' => ['nullable', 'in:mail,calendar'],
        ]);

        $outreach = match (true) {
            isset($options['lead']) => $records->describe(Lead::with(Outreach::CONTACT)->findOrFail($options['lead'])),
            isset($options['contact']) => $records->describe(Contact::findOrFail($options['contact'])),
            default => null,
        };
        if ($outreach && ! $outreach['blocked'] && $outreach['email'] && SalesOutreach::blockedRecipient($outreach['email'])) {
            $outreach['blocked'] = true;
        }

        try {
            $reply = isset($options['reply']) ? $history->replyTarget((int) $options['reply']) : null;
        } catch (OutlookException $error) {
            return redirect()->route('outlook.index')->with('error', $error->getMessage());
        }

        return Inertia::render('Outlook', [
            'reply' => $reply,
            'recipient' => ($outreach['blocked'] ?? false) ? null : ($outreach['email'] ?? null),
            'outreach' => $outreach,
            'tab' => $options['tab'] ?? 'mail',
        ])->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function execute(
        OutlookRequest $request,
        string $operation,
        OutlookForwarder $forwarder,
        OutlookGateway $gateway,
        OutlookActions $actions,
        OutlookHistory $history,
        OutlookRecords $records
    ): JsonResponse {
        $fields = $request->validated();
        try {
            if ($operation === 'check') {
                $request->session()->forget('outlook_verified');
                $configured = $forwarder->configured();
                if ($configured) {
                    $gateway->check();
                    $request->session()->put('outlook_verified', $this->connection());
                }

                $result = ['data' => [
                    'configured' => $configured, 'connected' => $configured,
                    'session_key' => substr(hash_hmac('sha256', 'mail-state:'.$request->user()->getKey().':'.$request->session()->getId(), config('app.key')), 0, 24),
                    'account' => $forwarder->accountKey(), 'sync' => $history->syncState(),
                    'templates' => config('services.outlook.templates'),
                ] + $forwarder->identity(), 'status' => 200, 'cursor' => null];
            } elseif (in_array($operation, ['message', 'follow-up'], true)) {
                if (isset($fields['event_id'])) {
                    $record = isset($fields['lead_id']) ? Lead::findOrFail($fields['lead_id']) : Contact::findOrFail($fields['contact_id']);
                    $fields['message_id'] = $history->eventMessage((int) $fields['event_id'], $record);
                }
                $result = $gateway->read('message', $fields);
                $message = $actions->describe($result['data']);
                if (($fields['with_context'] ?? false) && in_array($message['direction'], ['inbound', 'outbound'], true)
                    && $request->session()->get('outlook_verified') === $this->connection()) {
                    try {
                        $message['crm'] = $records->details($message, $fields, $request->user(), false);
                    } catch (OutlookException $exception) {
                        $message['crm_error'] = $exception->getMessage();
                    }
                }
                unset($message['correlation_key'],$message['internetMessageId']);
                $result['data'] = $operation === 'follow-up' ? $actions->followUp($message, (int) $fields['recipient']) : $message;
            } elseif (in_array($operation, OutlookRequest::READS, true)) {
                $result = $gateway->read($operation, $fields);
            } elseif ($operation === 'availability') {
                $result = $gateway->availability($fields);
            } else {
                if ($request->session()->get('outlook_verified') !== $this->connection()) {
                    throw new OutlookException(409, 'check_required', 'Reopen Outlook to verify the current mailbox before making changes.');
                }
                $result = $operation === 'sync'
                    ? ['data' => $history->sync($gateway), 'status' => 200, 'cursor' => null]
                    : $actions->run($request->user(), $operation, $fields);
            }

            return response()->json($result, 200, self::PRIVATE_HEADERS);
        } catch (OutlookException $error) {
            return response()->json([
                'message' => $error->getMessage(),
                'reason' => $error->reason,
                'uncertain' => $error->uncertain,
            ], $error->status, self::PRIVATE_HEADERS);
        }
    }

    public function connection(): string
    {
        return hash_hmac('sha256', json_encode([
            config('services.outlook.url'), config('services.outlook.key'), config('services.outlook.mailbox'), config('services.outlook.address'), config('services.outlook.aliases'), DemoState::sole()->generation,
        ], JSON_THROW_ON_ERROR), config('app.key'));
    }
}
