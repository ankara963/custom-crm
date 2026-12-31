<?php

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [HandleInertiaRequests::class]);
        $middleware->trimStrings(except: ['intake.*.password']);
        $middleware->redirectUsersTo('/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['intake', 'id_document', 'proof_of_address']);
        $exceptions->respond(function (Response $response): Response {
            $status = $response->getStatusCode();
            if (in_array($status, [403, 404, 419, 500, 503], true)
                && ! request()->expectsJson() && ! app()->runningInConsole()) {
                return Inertia\Inertia::render('Error', ['status' => $status])
                    ->toResponse(request())->setStatusCode($status);
            }

            return $response;
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'outlook/api/*') || $request->expectsJson(),
        );
    })->create();
