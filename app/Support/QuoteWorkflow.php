<?php

namespace App\Support;

use App\Http\Requests\QuoteRequest;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Quote;
use Illuminate\Validation\ValidationException;

final class QuoteWorkflow
{
    public function __construct(private BusinessClock $clock) {}

    /** @return array{quote_id:int,deal_id:int} */
    public function save(QuoteRequest $request, Deal $deal, ?Quote $draft = null): array
    {
        $operation = $draft ? "quote.edit:{$draft->id}" : "quote.create:{$deal->id}";

        return ActionReceipt::run($request, $operation, function () use ($request, $deal, $draft): array {
            [$job, $working] = $this->lock($request, $deal, $draft);
            $terms = QuoteTerms::calculate($request->validated());
            $now = $this->clock->now()->utc();
            $quote = $working ?? $job->quotes()->make([
                'version' => 1 + (int) $job->quotes()->max('version'),
                'created_by' => $request->user()->id,
                'status' => 'draft',
                'created_at' => $now,
            ]);
            $quote->fill([
                'amount_cents' => $terms->cents,
                'payment_type' => $terms->type,
                'private_notes' => $request->validated('private_notes'),
                'revision' => $working ? $working->revision + 1 : 1,
                'updated_at' => $now,
            ])->save();
            if ($working) {
                $quote->rows()->delete();
            }
            $quote->rows()->createMany($terms->rows);
            $job->increment('version');

            return ['quote_id' => $quote->id, 'deal_id' => $job->id];
        });
    }

    /** @return array{quote_id:int,deal_id:int} */
    public function give(QuoteRequest $request, Quote $quote): array
    {
        return ActionReceipt::run($request, "quote.give:{$quote->id}", function () use ($request, $quote): array {
            [$job, $draft] = $this->lock($request, $quote->deal, $quote);
            $terms = QuoteTerms::recheck($draft);
            $actor = $request->user();
            $when = LocalTime::parse($request->validated('occurred_at'), $request->validated('offset'));
            $earliest = $job->currentQuote?->given_at ?? $job->converted_at;
            if ($when->greaterThan($this->clock->now()) || $when->lessThan($earliest->copy()->startOfMinute())) {
                throw ValidationException::withMessages(['occurred_at' => 'Choose a time from conversion or the previous quote through the current demo time.']);
            }
            $draft->update([
                'status' => 'given', 'given_by' => $actor->id, 'given_at' => $when,
                'channel' => $request->validated('channel'), 'revision' => $draft->revision + 1,
            ]);
            $job->update(['current_quote_id' => $draft->id, 'version' => $job->version + 1]);
            $action = $request->validated('request_key');
            History::record($job->lead, $actor, 'given', [
                'Version' => $draft->version,
                'Amount' => QuoteTerms::dollars($terms->cents),
                'Channel' => ucfirst(str_replace('_', ' ', $draft->channel)),
                'Outcome' => 'Quote given · manual demo record only',
            ], $draft, $action, $when);
            if (DealStages::markPending($job->lead)) {
                History::record($job->lead, $actor, 'pending', [
                    'Stage' => ['old' => 'New lead', 'new' => 'Pending'],
                ], $draft, $action, $when);
            } else {
                $job->lead->increment('version');
            }

            return ['quote_id' => $draft->id, 'deal_id' => $job->id];
        });
    }

    /**
     * Caller holds the inquiry and deal locks. Resolve the exact given version
     * the operator reviewed, even while a replacement draft exists.
     */
    public static function currentGiven(Deal $deal, int $expectedId): Quote
    {
        $current = Deal::whereKey($deal->id)->lockForUpdate()->value('current_quote_id');
        $quote = $deal->quotes()->whereKey($expectedId)->where('status', 'given')->lockForUpdate()->first();
        if (! $quote || $current !== $expectedId) {
            throw ValidationException::withMessages(['current_quote_id' => 'The current quote changed. Review the latest version.']);
        }

        return $quote;
    }

    /** @return array{Deal,Quote|null} */
    private function lock(QuoteRequest $request, Deal $deal, ?Quote $expected): array
    {
        $lead = Lead::lockForUpdate()->findOrFail($deal->lead_id);
        $job = Deal::lockForUpdate()->findOrFail($deal->id);
        $job->setRelation('lead', $lead);
        DealStages::assertCanQuote($lead);
        $lead->setRelation('deal', $job);
        SalesOutreach::ensureAllowed($lead);
        if ((int) $job->current_quote_id !== (int) $request->validated('current_quote_id')) {
            throw ValidationException::withMessages(['current_quote_id' => 'The given version changed. Compare it with your copy before continuing.']);
        }
        if ($job->current_quote_id) {
            $job->setRelation('currentQuote', self::currentGiven($job, $job->current_quote_id));
        }
        $working = $job->quotes()->where('status', 'draft')->lockForUpdate()->first();
        if ($working?->id !== $expected?->id || ($working && $working->revision !== (int) $request->validated('revision'))
            || $job->version !== (int) $request->validated('deal_version')) {
            throw ValidationException::withMessages(['revision' => 'This draft or deal changed in another tab. Compare the latest saved terms before continuing.']);
        }

        return [$job, $working];
    }
}
