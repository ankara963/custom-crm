<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        config([
            'database.connections.sqlite.transaction_mode' => 'IMMEDIATE',
            'database.connections.sqlite.busy_timeout' => 5000,
            'inertia.history.encrypt' => true,
            'mail.default' => 'array',
            'mail.mailers' => ['array' => ['transport' => 'array']],
            'queue.default' => 'sync',
            'broadcasting.default' => 'null',
        ]);
    }

    public function boot(): void
    {
        Gate::define('admin', static fn (User $user): bool => $user->active && $user->role === 'admin' && $user->demo_account === 'alex');

        // Applies in web requests, queue workers, scheduled commands and retries.
        Http::preventStrayRequests();
    }
}
