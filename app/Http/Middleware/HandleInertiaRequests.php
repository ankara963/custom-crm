<?php

namespace App\Http\Middleware;

use App\Models\Broker;
use App\Models\DemoState;
use App\Models\Service;
use App\Models\User;
use App\Support\BusinessClock;
use App\Support\LeadIntake;
use App\Support\LiveCalls;
use App\Support\RecordReturn;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    public function share(Request $request): array
    {
        $shared = [
            ...parent::share($request),
            'flash' => fn () => ['success' => $request->session()->get('success'), 'invoice_id' => $request->session()->get('invoice_id')],
        ];
        $user = $request->user();
        if (! $user?->active || ! $user->demo_account) {
            return $shared;
        }

        $now = app(BusinessClock::class)->now();

        return [
            ...$shared,
            'returnTo' => RecordReturn::from($request),
            'auth' => ['user' => $user->only(['id', 'name', 'email', 'role']), 'canReport' => $user->can('admin'), 'canOutlook' => $user->can('admin'), 'canDial' => app(LiveCalls::class)->available()],
            'now' => $now->format('Y-m-d\TH:i'),
            'callOutcomes' => config('leviosa.call_outcomes'),
            'today' => $now->toDateString(),
            'leadUploadLimits' => LeadIntake::uploadLimits(),
            'timezone' => $now->timezoneName,
            'generation' => fn () => DemoState::firstOrFail()->generation,
            'staff' => fn () => User::whereNotNull('demo_account')->orderBy('name')->get(['id', 'name', 'active']),
            'brokers' => fn () => Broker::orderBy('name')->get(['id', 'name', 'active']),
            'services' => fn () => Service::orderBy('name')->get(['id', 'name', 'active']),
        ];
    }
}
