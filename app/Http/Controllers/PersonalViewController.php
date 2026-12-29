<?php

namespace App\Http\Controllers;

use App\Http\Requests\PersonalViewRequest;
use App\Models\PersonalView;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PersonalViewController extends Controller
{
    public function store(PersonalViewRequest $request): RedirectResponse
    {
        $view = PersonalView::create([
            ...$request->validated(),
            'user_id' => $request->user()->id,
            'module' => 'leads',
        ]);

        return to_route('leads.index', ['saved' => $view->id])->with('success', 'Personal view saved.');
    }

    public function update(PersonalViewRequest $request, PersonalView $view): RedirectResponse
    {
        $view->update($request->validated());

        return to_route('leads.index', ['saved' => $view->id])->with('success', 'Personal view updated.');
    }

    public function destroy(Request $request, PersonalView $view): RedirectResponse
    {
        abort_unless($view->user_id === $request->user()->id && $view->module === 'leads', 404);
        $view->delete();

        return to_route('leads.index')->with('success', 'Personal view removed.');
    }
}
