<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Support\ActionReceipt;
use App\Support\ContactKeys;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ContactController extends Controller
{
    public function index(Request $request): Response
    {
        $q = Str::lower(Str::limit(trim($request->string('q', '', true)->value()), 120, ''));
        $owner = $request->integer('owner', strict: true);
        $contacts = Contact::select('id', 'name', 'company', 'email', 'phone', 'owner_id', 'do_not_contact_at')
            ->with('owner:id,name')
            ->withCount(['leads', 'leads as deals_count' => fn (Builder $leads) => $leads->whereHas('deal')])
            ->when($owner, fn (Builder $query) => $query->where('owner_id', $owner))
            ->when($q !== '', function (Builder $query) use ($q): void {
                $query->where(function (Builder $match) use ($q): void {
                    $match->whereRaw('instr(lower(name), ?) > 0', [$q])
                        ->orWhereRaw('instr(lower(company), ?) > 0', [$q])
                        ->orWhereRaw('instr(normalized_email, ?) > 0', [$q]);
                    if (preg_match('/^[+()\d.\s-]+$/', $q) && ($digits = ContactKeys::phone($q))) {
                        $match->orWhereRaw('instr(normalized_phone, ?) > 0', [$digits]);
                    }
                });
            })->orderBy('name')->orderBy('id')->paginate(20)->withQueryString();

        return Inertia::render('Contacts', ['contacts' => $contacts, 'filters' => compact('q', 'owner')]);
    }

    public function update(Request $request, Contact $contact): RedirectResponse
    {
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'required_without:phone', 'string', 'max:254', 'email:rfc'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:40', 'regex:/^\+?(?:[ ().-]*[0-9]){7,15}[ ().-]*$/D'],
            'company' => ['nullable', 'string', 'max:150'],
        ]);

        ActionReceipt::run($request, "profile:{$contact->id}", function () use ($contact, $data): array {
            $current = Contact::lockForUpdate()->findOrFail($contact->id);
            if ($current->version !== (int) $data['version']) {
                throw ValidationException::withMessages(['version' => 'This profile changed. Reload and review the latest details.']);
            }

            $current->fill($data);
            $current->version++;
            $current->save();

            return ['contact_id' => $current->id];
        });

        return back()->with('success', 'Profile updated. Original inquiries are unchanged.');
    }
}
