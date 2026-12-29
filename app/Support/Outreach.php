<?php

namespace App\Support;

use App\Models\Contact;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

final class Outreach
{
    public const CONTACT = 'contact:id,name,email,phone,version,do_not_contact_at';

    private const PHONE_PATTERN = '^[+]?([ ().-]*[0-9]){7,15}[ ().-]*$';

    /**
     * A linked inquiry is a historical snapshot. Even a missing or inaccessible
     * contact must never silently reactivate the inquiry's old destinations.
     *
     * @return array{name:?string,phone:?string,email:?string,phone_conflict:bool,email_conflict:bool,lead_id:?int,contact_id:?int,contact_version:?int,blocked:bool,do_not_contact:bool,version:string}
     */
    public static function for(Lead|Contact $record): array
    {
        $lead = $record instanceof Lead ? $record : null;
        $person = $lead?->contact_id ? $lead->contact : $record;
        $phone = preg_match('/'.self::PHONE_PATTERN.'/D', (string) $person?->phone) ? $person->phone : null;
        $email = filled($person?->email) ? $person->email : null;
        // Keep the destination fingerprint compatible with existing drafts. Check permissions live.
        $details = [
            'name' => $person?->name,
            'phone' => $phone,
            'email' => $email,
            'phone_conflict' => $lead && ContactKeys::phone($lead->phone) !== ContactKeys::phone($phone),
            'email_conflict' => $lead && ContactKeys::email($lead->email) !== ContactKeys::email($email),
            'lead_id' => $lead?->id,
            'contact_id' => $person instanceof Contact ? $person->id : null,
        ];

        return $details + [
            'contact_version' => $person instanceof Contact ? $person->version : null,
            'do_not_contact' => $person instanceof Contact && $person->do_not_contact_at !== null,
            'blocked' => $lead ? SalesOutreach::blocked($lead) : $record->do_not_contact_at !== null,
            'version' => hash_hmac('sha256', json_encode([$details, $person?->version], JSON_THROW_ON_ERROR), config('app.key')),
        ];
    }

    /** @param Builder<Lead> $query */
    public static function withPhone(Builder $query): void
    {
        $query->where(fn (Builder $unlinked) => $unlinked->whereNull('contact_id')->where(self::dialable(...)))
            ->orWhereHas('contact', self::dialable(...));
    }

    private static function dialable(Builder $query): void
    {
        if ($query->getConnection()->getDriverName() !== 'sqlite') {
            $query->whereRaw('phone REGEXP ?', [self::PHONE_PATTERN]);

            return;
        }

        // SQLite has no built-in REGEXP. Check the same characters and digit count.
        $query->whereRaw("phone NOT GLOB '*[^0-9+ ().-]*' AND instr(substr(phone, 2), '+') = 0")
            ->whereRaw("length(replace(replace(replace(replace(replace(replace(phone, '+', ''), ' ', ''), '(', ''), ')', ''), '.', ''), '-', '')) BETWEEN 7 AND 15");
    }

    public static function requirePhone(Lead $lead, ?string $version = null): void
    {
        SalesOutreach::ensureAllowed($lead);
        $current = self::for($lead);
        if (! $current['phone']) {
            throw ValidationException::withMessages(['phone' => 'No current phone. Add a number to the '.($lead->contact_id ? 'linked contact' : 'inquiry').' before scheduling or starting a call.']);
        }
        if ($version !== null && ! hash_equals($current['version'], $version)) {
            throw ValidationException::withMessages(['phone' => 'Contact details changed. Reopen the panel and review the current phone.']);
        }
    }
}
