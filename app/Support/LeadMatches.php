<?php

namespace App\Support;

use App\Models\Contact;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class LeadMatches
{
    /** @return array{contacts: mixed, leads: mixed} */
    public function suggestions(?string $email, ?string $phone, ?int $exclude): array
    {
        $matches = $this->criteria($email, $phone);
        $contacts = Contact::query()->where($matches)
            ->orderBy('name')->orderBy('id')->limit(10)->get(['id', 'name', 'email', 'phone', 'do_not_contact_at']);
        $leads = Lead::query()->where($matches)
            ->when($exclude, fn (Builder $query) => $query->whereKeyNot($exclude))
            ->with(['owner:id,name', 'broker:id,name'])
            ->orderByDesc('entered_at')->orderByDesc('id')->limit(10)->get()
            ->map(fn (Lead $lead): array => [
                ...$lead->only('id', 'name', 'email', 'phone', 'stage'),
                'owner' => $lead->owner->name,
                'referrer' => $lead->broker?->name ?? ucfirst($lead->source),
            ]);

        return compact('contacts', 'leads');
    }

    public function resolve(?string $email, ?string $phone, ?int $contactId, bool $separate, ?Lead $editing = null): ?Contact
    {
        $matches = $this->criteria($email, $phone);
        if ($contactId) {
            $contact = Contact::query()->where($matches)->find($contactId);
            if (! $contact || $separate) {
                throw ValidationException::withMessages(['contact_id' => 'Choose a matching contact or keep this inquiry separate.']);
            }

            return $contact;
        }

        if ($separate) {
            return null;
        }

        $contacts = Contact::query()->where($matches);
        $leads = Lead::query()->where($matches);
        if ($editing) {
            $leads->whereKeyNot($editing->id);
            if ($editing->contact_id) {
                $contacts->whereKeyNot($editing->contact_id);
                $leads->where(fn (Builder $query) => $query->whereNull('contact_id')->orWhere('contact_id', '!=', $editing->contact_id));
            }
        }

        if ($contacts->exists() || $leads->exists()) {
            throw ValidationException::withMessages([
                'contact_id' => 'Review the matching records and choose how to proceed.',
            ]);
        }

        return null;
    }

    private function criteria(?string $email, ?string $phone): \Closure
    {
        $email = ContactKeys::email($email);
        $phone = ContactKeys::phone($phone);

        return function (Builder $query) use ($email, $phone): void {
            if (! $email && ! $phone) {
                $query->whereRaw('1 = 0');
            }
            if ($email) {
                $query->where('normalized_email', $email);
            }
            if ($phone) {
                $query->orWhere('normalized_phone', $phone);
            }
        };
    }
}
