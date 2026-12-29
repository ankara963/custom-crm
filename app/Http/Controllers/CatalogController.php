<?php

namespace App\Http\Controllers;

use App\Models\Broker;
use App\Models\Service;
use App\Support\DemoDataset;
use App\Support\OutlookForwarder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CatalogController extends Controller
{
    public function index(DemoDataset $dataset, OutlookForwarder $forwarder): Response
    {
        Gate::authorize('admin');

        return Inertia::render('Setup', ['canResetDemo' => $dataset->supportsSamples(), 'outlookSender' => $forwarder->identity()['from']]);
    }

    public function store(Request $request, string $directory): RedirectResponse
    {
        Gate::authorize('admin');
        $entry = $directory === 'brokers' ? new Broker : new Service;
        $entry->code = 'demo-'.Str::uuid();

        return $this->save($request, $entry);
    }

    public function update(Request $request, string $directory, int $id): RedirectResponse
    {
        Gate::authorize('admin');
        $entry = $directory === 'brokers' ? Broker::findOrFail($id) : Service::findOrFail($id);

        return $this->save($request, $entry);
    }

    private function save(Request $request, Broker|Service $entry): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'active' => ['sometimes', 'boolean']]);
        $name = Str::squish($data['name']);
        if ($name === '' || $entry->newQuery()->where('normalized_name', Str::lower($name))
            ->when($entry->exists, fn ($query) => $query->whereKeyNot($entry->id))->exists()) {
            throw ValidationException::withMessages(['name' => 'Enter a unique name, including archived entries.']);
        }
        $entry->name = $name;
        $entry->active = $data['active'] ?? ($entry->exists ? $entry->active : true);
        $entry->save();

        return back()->with('success', $name.' saved.');
    }
}
