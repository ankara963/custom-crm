<?php

namespace App\Http\Middleware;

use App\Models\DemoState;
use App\Support\DemoDataset;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class CurrentGeneration
{
    public function handle(Request $request, Closure $next): Response
    {
        return DB::transaction(function () use ($request, $next): Response {
            $state = DemoState::where('target', DemoDataset::TARGET)->lockForUpdate()->first();
            if (! $state || $request->input('generation') !== $state->generation) {
                throw ValidationException::withMessages([
                    'generation' => 'The demo has been reset. Reload before making another change.',
                ]);
            }

            $response = $next($request);
            // Laravel renders controller exceptions inside the HTTP pipeline.
            // Force a rollback even when an exception was already rendered.
            if (isset($response->exception) || $response->getStatusCode() >= 400) {
                throw new HttpResponseException($response);
            }

            return $response;
        });
    }
}
