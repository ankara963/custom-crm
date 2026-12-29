<?php

namespace App\Http\Controllers;

use App\Support\ContactKeys;
use App\Support\DemoDataset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SessionController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Login');
    }

    public function store(Request $request, DemoDataset $dataset): RedirectResponse
    {
        $dataset->assertStorage();
        $fields = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:256'],
        ]);
        $fields['email'] = ContactKeys::email($fields['email']);
        $key = 'crm-login:'.hash('sha256', $fields['email'].'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Too many sign-in attempts. Try again in a minute.']);
        }

        if (! Auth::attempt($fields + ['active' => true, 'demo_account' => ['alex', 'sam']])) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'We could not sign you in. Check your demo email and password.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        return redirect()->intended(route('home'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        return to_route('login');
    }
}
