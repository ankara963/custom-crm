<?php

namespace App\Http\Controllers;

use App\Support\DemoDataset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class DemoResetController extends Controller
{
    public function store(Request $request, DemoDataset $dataset): RedirectResponse
    {
        Gate::authorize('admin');
        abort_unless($dataset->supportsSamples(), 403);
        $request->validate(['confirmation' => ['required', 'string', 'in:RESET']]);
        $dataset->reset();
        Inertia::clearHistory();

        return to_route('setup')->with('success', 'Sample records restored. Staff sign-ins are unchanged.');
    }
}
