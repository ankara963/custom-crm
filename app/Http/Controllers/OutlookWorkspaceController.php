<?php

namespace App\Http\Controllers;

use App\Support\OutlookException;
use App\Support\OutlookGateway;
use App\Support\OutlookRecords;
use App\Support\OutlookReminders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class OutlookWorkspaceController
{
    private const HEADERS = ['Cache-Control' => 'private, no-store'];

    public function __invoke(Request $request, string $action, OutlookController $mailbox, OutlookGateway $gateway, OutlookRecords $records, OutlookReminders $reminders): JsonResponse
    {
        try {
            if ($request->session()->get('outlook_verified') !== $mailbox->connection()) {
                throw new OutlookException(409, 'check_required', 'Reopen Outlook to verify this mailbox.');
            }

            $id = ['string', 'max:1024', 'regex:~^[A-Za-z0-9_+/=-]+$~D'];
            $number = ['integer', 'min:1'];
            $message = ['message_id' => ['required', ...$id]];
            $rules = match ($action) {
                'records' => ['query' => ['required_without:contact_id', 'string', 'min:2', 'max:254'], 'contact_id' => ['required_without:query', ...$number, 'prohibits:query']],
                'context' => $message,
                'associate' => $message + [
                    'revision' => ['required', 'string', 'size:64'],
                    'unlink' => ['sometimes', 'accepted'],
                    'confirm_other_address' => ['sometimes', 'accepted'],
                    'lead_id' => ['required_without_all:contact_id,unlink', ...$number, 'prohibits:contact_id,unlink'],
                    'contact_id' => ['required_without_all:lead_id,unlink', ...$number, 'prohibits:unlink'],
                    'version' => ['required_without:unlink', 'string', 'size:64'],
                ],
                'links' => ['ids' => ['required', 'array', 'list', 'max:100'], 'ids.*' => ['required', ...$id, 'distinct:strict']],
                'reminder' => ['event_id' => ['required', ...$number], 'deadline' => ['required', 'string', 'date', 'max:40', 'regex:/(Z|[+-]\d\d:\d\d)$/D', 'after:now']],
                'dismiss' => ['id' => ['required', ...$number]],
                'reminders' => [],
            };
            if (in_array($action, ['associate', 'reminder', 'dismiss'], true)) {
                $rules['confirmed'] = ['required', 'accepted'];
            }
            $fields = Validator::make($request->json()->all(), $rules)->validate();
            $actor = $request->user();
            $data = match ($action) {
                'records' => $records->search($fields),
                'context', 'associate' => $records->details($gateway->read('message', $fields)['data'], $fields, $actor, $action === 'associate'),
                'links' => $records->classify($fields['ids']),
                'reminder' => $reminders->schedule($actor, $fields['event_id'], $fields['deadline']),
                'reminders' => $reminders->due($actor),
                'dismiss' => $reminders->dismiss($actor, $fields['id']),
            };

            return response()->json(['data' => $data, 'status' => 200, 'cursor' => null], 200, self::HEADERS);
        } catch (OutlookException $error) {
            return response()->json(['message' => $error->getMessage(), 'reason' => $error->reason, 'uncertain' => false], $error->status, self::HEADERS);
        }
    }
}
