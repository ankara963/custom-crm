<?php

namespace App\Http\Controllers;

use App\Support\ReportFilters;
use App\Support\ReportQuery;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function __invoke(Request $request, ReportQuery $reports): Response
    {
        $props = ['views' => ReportFilters::VIEWS, 'issues' => [], 'report' => null];
        try {
            $props['report'] = $reports->run($request->user(), $request->query());
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                throw $e;
            }
            // A direct GET with an invalid range must be correctable without a redirect loop.
            $props['issues'] = $e->errors();
        }

        return Inertia::render('Reports', $props)->toResponse($request)->header('Cache-Control', 'private, no-store');
    }
}
