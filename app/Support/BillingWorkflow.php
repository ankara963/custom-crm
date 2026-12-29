<?php

namespace App\Support;

use App\Http\Requests\BillingRequest;
use App\Models\Deal;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class BillingWorkflow
{
    public function __construct(private BusinessClock $clock) {}

    /** @return array{deal_id:int,invoice_id:int,receipt_id?:int,signature_id?:int,task_id?:?int} */
    public function record(BillingRequest $request, Deal $selected): array
    {
        $command = $request->command();
        $operation = $request->route()->getName();
        $actor = $request->user();
        $key = strtolower($request->validated('request_key'));

        return ActionReceipt::run($request, $operation, function () use ($selected, $command, $operation, $actor, $key): array {
            [$deal, $quote, $invoice] = $this->lock($selected, $command['quote_id']);
            if ($operation === 'billing.complete') {
                if (! $invoice || $deal->lead->stage !== 'Closed' || $deal->completed_at) {
                    throw ValidationException::withMessages(['stage' => 'Only Closed work can be completed.']);
                }

                return $this->completeWork($deal, $invoice, $command, $actor, $key);
            }

            $signed = $operation === 'billing.signature';
            $when = $signed ? CarbonImmutable::parse($command['occurred_at'], 'UTC')
                : $this->receivedAt($command['received_on'], $deal->closed_at ?? $quote->given_at);
            if ($when->lt($quote->given_at)) {
                throw ValidationException::withMessages([
                    $signed ? 'occurred_at' : 'received_on' => 'Use the date the selected quote was given or later.',
                ]);
            }
            if (! $invoice) {
                $cause = $signed ? 'signature' : 'receipt';
                $invoice = InvoiceLedger::issue($deal, $quote, $actor, $cause, $when);
                DealStages::advance($deal->lead, 'Closed');
                History::record($deal->lead, $actor, 'closed', [
                    'Stage' => ['old' => 'Pending', 'new' => 'Closed'], 'Cause' => ucfirst($cause),
                    'Agreed total' => QuoteTerms::dollars($invoice->total_cents), 'Invoice ID' => $invoice->id,
                ], $deal, $key, $when);
            }

            $result = ['deal_id' => $deal->id, 'invoice_id' => $invoice->id];
            if ($signed) {
                return $result + ['signature_id' => $this->recordSignature($deal, $invoice, $actor, $command['reference'], $when, $key)];
            }
            $receipt = InvoiceLedger::post($invoice, $actor, $command['amount_cents'], $command['received_on'],
                $command['reference'], $key, $this->clock->now()->utc());
            History::record($deal->lead, $actor, 'receipt', [
                'Amount' => QuoteTerms::dollars($receipt->amount_cents), 'Reference' => $receipt->reference, 'Invoice ID' => $invoice->id,
            ], $receipt, $key, $when);

            return $result + ['receipt_id' => $receipt->id];
        }, $command);
    }

    /** @return array{Deal, Quote, ?Invoice} */
    private function lock(Deal $selected, int $quoteId): array
    {
        $lead = Lead::lockForUpdate()->findOrFail($selected->lead_id);
        $deal = Deal::where('lead_id', $lead->id)->where('contact_id', $lead->contact_id)->lockForUpdate()->findOrFail($selected->id);
        $deal->setRelation('lead', $lead);
        abort_unless($deal->contact && $deal->service && (! $lead->broker_id || $lead->broker), 404);

        if (! $lead->converted_at || $lead->parked_at || ! in_array($lead->stage, ['Pending', 'Closed', 'Completed'], true)) {
            throw ValidationException::withMessages(['stage' => 'Choose an active deal with a given quote.']);
        }
        if ($deal->current_quote_id !== $quoteId) {
            throw ValidationException::withMessages(['quote_id' => 'The selected version has changed. Review current terms before continuing.']);
        }
        $quote = QuoteWorkflow::currentGiven($deal, $quoteId);
        if ($quote->declined_at) {
            throw ValidationException::withMessages(['quote_id' => 'This quote was declined. Reopen the deal and give a revised quote before recording a sale.']);
        }
        if ($lead->stage === 'Pending') {
            $lead->setRelation('deal', $deal);
            SalesOutreach::ensureAllowed($lead);
        }
        $invoice = $deal->invoice()->lockForUpdate()->first();
        $alreadyAccepted = $invoice && $deal->closed_at && $deal->accepted_quote_id === $quoteId
            && $invoice->quote_id === $quoteId && $invoice->total_cents === $deal->accepted_total_cents
            && $invoice->contact_id === $deal->contact_id;
        $readyToClose = ! $invoice && ! $deal->accepted_quote_id && ! $deal->closed_at;
        if (! $quote->given_at || $deal->billing_gap || ($lead->stage === 'Pending' ? ! $readyToClose : ! $alreadyAccepted)) {
            throw ValidationException::withMessages(['stage' => 'Billing history needs review before this job can change.']);
        }

        return [$deal, $quote, $invoice];
    }

    /** A date-only payment on the quote or issue day cannot precede that event. */
    private function receivedAt(string $date, CarbonImmutable $earliest): CarbonImmutable
    {
        $now = $this->clock->now();
        $local = $date === $now->toDateString() ? $now : CarbonImmutable::parse($date, $now->timezone);
        if ($date === $earliest->setTimezone($now->timezone)->toDateString() && $local->lt($earliest)) {
            return $earliest;
        }

        return $local->utc();
    }

    private function recordSignature(Deal $deal, Invoice $invoice, User $actor, string $reference, CarbonImmutable $when, string $key): int
    {
        $existing = $deal->signature()->lockForUpdate()->first();
        if ($existing) {
            if ($existing->reference !== $reference || ! $existing->occurred_at->equalTo($when)) {
                throw ValidationException::withMessages(['reference' => 'This deal already has a different signed agreement confirmation. Review its history.']);
            }

            return $existing->id;
        }
        $recorded = $this->clock->now()->utc();
        $signature = $deal->signature()->create([
            'actor_id' => $actor->id, 'reference' => $reference, 'occurred_at' => $when,
            'created_at' => $recorded, 'updated_at' => $recorded,
        ]);
        History::record($deal->lead, $actor, 'signature', [
            'Reference' => $reference, 'Invoice ID' => $invoice->id,
        ], $signature, $key, $when);

        return $signature->id;
    }

    private function completeWork(Deal $deal, Invoice $invoice, array $command, User $actor, string $key): array
    {
        $now = $this->clock->now();
        if ($deal->closed_at->gt($now)) {
            throw ValidationException::withMessages(['stage' => 'The completion date cannot precede the first close.']);
        }
        $deal->update([
            'completed_by' => $actor->id, 'completed_at' => $now->utc(), 'completion_note' => $command['note'], 'updated_at' => $now->utc(),
        ]);
        DealStages::advance($deal->lead, 'Completed');
        History::record($deal->lead, $actor, 'completed', array_filter([
            'Stage' => ['old' => 'Closed', 'new' => 'Completed'], 'Note' => $command['note'], 'Invoice ID' => $invoice->id,
        ], fn ($value) => $value !== null), $deal, $key);
        $taskId = null;
        if ($command['callback']) {
            $writer = new ActivityWriter($deal->lead, $actor, $key, $now);
            $taskId = $writer->execute('schedule', [
                'kind' => 'call', 'subject' => 'Collections follow-up · '.$invoice->number,
                'assignee_id' => $command['assignee_id'], 'due_at' => $command['due_at'], 'due_offset' => $command['due_offset'],
            ], null)['task_id'];
        }

        return ['deal_id' => $deal->id, 'invoice_id' => $invoice->id, 'task_id' => $taskId];
    }
}
