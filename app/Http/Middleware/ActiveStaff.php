<?php

namespace App\Http\Middleware;

use App\Support\DemoDataset;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ActiveStaff
{
    public function __construct(private readonly DemoDataset $dataset) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->dataset->assertStorage();
        $actor = $request->user();
        if (! $actor?->active || ! in_array($actor->demo_account, ['sam', 'alex'], true)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort(403);
        }

        return $next($request);
    }
}
