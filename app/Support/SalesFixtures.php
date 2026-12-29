<?php

namespace App\Support;

use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\LeadEvent;
use App\Models\Quote;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class SalesFixtures
{
    /** Adds only Phase 2 records. Used on fresh seed, reset and in-place Phase 1 upgrades. */
    public static function import(): void
    {
        DB::transaction(function (): void {
            foreach (Contact::whereNull('owner_id')->get() as $contact) {
                $owner = $contact->leads()->oldest('entered_at')->value('owner_id');
                if ($owner) {
                    Contact::withoutTimestamps(fn () => $contact->update(['owner_id' => $owner]));
                }
            }
            NextAction::migrateEntries();
            $sam = User::where('demo_account', 'sam')->first();
            $jo = Lead::where('key', 'demo-jo')->first();
            if ($jo && $sam && ! Task::where('migration_key', 'sample-jo-callback')->exists()) {
                $at = CarbonImmutable::parse('2027-01-12 10:15', config('leviosa.timezone'))->utc();
                $task = Task::create([
                    'id' => 1, 'lead_id' => $jo->id, 'assignee_id' => $sam->id, 'kind' => 'call', 'subject' => 'Follow up on the quote',
                    'due_at' => CarbonImmutable::parse('2027-01-15 10:00', config('leviosa.timezone'))->utc(),
                    'migration_key' => 'sample-jo-callback', 'created_at' => $at, 'updated_at' => $at,
                ]);
                Lead::withoutTimestamps(fn () => NextAction::sync($jo));
                self::sampleEvent(307, $jo, $at, 'task_scheduled', 'task', $task->id, ['Call' => $task->subject, 'Due' => 'Jan 15, 2027 at 10:00 AM'], $sam->id);
            }
            foreach ([
                'maya' => [1, 30000, ['2026-12-09']],
                'eli' => [2, 100000, ['2027-01-02', '2027-01-10', '2027-02-10', '2027-03-10']],
                'jo' => [3, 60000, ['2027-01-22']],
            ] as $key => [$id,$amount,$dates]) {
                $lead = Lead::where('key', 'demo-'.$key)->whereNotNull('converted_at')->whereDoesntHave('deal')->first();
                if (! $lead || ! $lead->service_id || ! $lead->contact_id) {
                    continue;
                }
                $given = $lead->converted_at->toImmutable();
                $owner = $lead->owner_id;
                $deal = Deal::create([
                    'id' => $id, 'lead_id' => $lead->id, 'contact_id' => $lead->contact_id, 'name' => $lead->name.' · '.$lead->service->name,
                    'service_id' => $lead->service_id, 'converted_by' => $owner, 'converted_at' => $given, 'created_at' => $given, 'updated_at' => $given,
                ]);
                $split = count($dates) > 1;
                $quote = Quote::create([
                    'id' => $id, 'deal_id' => $deal->id, 'version' => 1, 'status' => 'given', 'amount_cents' => $amount,
                    'payment_type' => $split ? 'installments' : 'full', 'created_by' => $owner, 'given_by' => $owner, 'channel' => 'phone',
                    'given_at' => $given, 'created_at' => $given, 'updated_at' => $given,
                ]);
                foreach ($dates as $position => $date) {
                    $quote->rows()->create([
                        'id' => $id * 10 + $position + 1, 'position' => $position + 1, 'kind' => $split ? 'installment' : 'full',
                        'amount_cents' => intdiv($amount, count($dates)), 'due_date' => $date, 'created_at' => $given, 'updated_at' => $given,
                    ]);
                }
                Deal::withoutTimestamps(fn () => $deal->update(['current_quote_id' => $quote->id]));
                self::sampleEvent(299 + $id * 2, $lead, $given, 'converted', 'deal', $deal->id, ['Deal' => $deal->name], $owner);
                self::sampleEvent(300 + $id * 2, $lead, $given, 'given', 'quote', $quote->id, ['Quote' => 'Version 1', 'Amount' => '$'.number_format($amount / 100, 2)], $owner);
                LeadEvent::withoutTimestamps(fn () => $lead->events()->where('type', 'updated')->where('occurred_at', $given)
                    ->where('changes->Stage->new', 'Pending')->update(['type' => 'pending', 'source_type' => 'quote', 'source_id' => $quote->id, 'action_id' => 'demo-given-'.$quote->id]));
            }
        });
    }

    private static function sampleEvent(int $id, Lead $lead, CarbonImmutable $at, string $type, string $source, int $sourceId, array $changes, int $actor): void
    {
        // A local Phase 1 rehearsal may have already used a proposed event ID.
        LeadEvent::forceCreate([
            ...(! LeadEvent::withoutGlobalScopes()->whereKey($id)->exists() ? ['id' => $id] : []),
            'lead_id' => $lead->id, 'actor_id' => $actor, 'type' => $type, 'changes' => $changes, 'occurred_at' => $at,
            'source_type' => $source, 'source_id' => $sourceId, 'action_id' => 'demo-'.$type.'-'.$sourceId, 'created_at' => $at, 'updated_at' => $at,
        ]);
    }
}
