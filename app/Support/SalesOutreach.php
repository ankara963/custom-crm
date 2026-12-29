<?php

namespace App\Support;

use App\Models\Contact;
use App\Models\DemoCall;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SalesOutreach
{
    /** @param Builder<Lead> $query */
    public static function allowed(Builder $query): void
    {
        $query->where(fn (Builder $leads) => $leads->whereNull('contact_id')
            ->orWhereHas('contact', fn (Builder $people) => $people->whereNull('do_not_contact_at')))
            ->whereDoesntHave('deal', fn (Builder $jobs) => $jobs->where('follow_up_status', 'declined')
                ->orWhere(fn (Builder $later) => $later->where('follow_up_status', 'postponed')
                    ->where('follow_up_at', '>', app(BusinessClock::class)->now()->utc())));
    }

    public static function blocked(Lead $lead): bool
    {
        return ($lead->contact_id && (! $lead->contact || $lead->contact->do_not_contact_at))
            || ($lead->converted_at && $lead->deal && $lead->deal->follow_up_status !== 'active');
    }

    public static function ensureAllowed(Lead $lead): void
    {
        if (self::blocked($lead)) {
            throw ValidationException::withMessages(['outreach' => 'Sales outreach is paused. Review the contact preference and deal follow-up status.']);
        }
    }

    /** @param list<string> $emails */
    public static function blockedRecipients(array $emails): bool
    {
        $keys = array_unique(array_filter(array_map(ContactKeys::email(...), $emails)));

        return $keys && Contact::whereNotNull('do_not_contact_at')->where(function (Builder $contacts) use ($keys): void {
            $contacts->whereIn('normalized_email', $keys)
                ->orWhereHas('leads', fn (Builder $leads) => $leads->whereIn('normalized_email', $keys));
        })->exists();
    }

    public static function blockedRecipient(string $email): bool
    {
        return self::blockedRecipients([$email]);
    }

    public static function cancel(Lead $lead, string $reason): int
    {
        DemoCall::where('lead_id', $lead->id)->whereIn('state', DemoCall::ACTIVE)->update(['state' => 'canceled']);
        // Keep internal work intact. Email-only deferrals use an explicitly marked task.
        $count = $lead->tasks()->whereIn('state', ['open', 'paused'])->where(fn (Builder $work) => $work->where('kind', 'call')->orWhere('sales_follow_up', true))->update([
            'state' => 'canceled', 'disposition' => $reason, 'revision' => DB::raw('revision + 1'),
            'canceled_at' => app(BusinessClock::class)->now()->utc(),
        ]);
        if ($count) {
            NextAction::sync($lead);
        }

        return $count;
    }
}
