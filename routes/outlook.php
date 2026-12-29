<?php

use App\Http\Controllers\OutlookController;
use App\Http\Controllers\OutlookWorkspaceController;
use App\Http\Requests\OutlookRequest;
use Illuminate\Support\Facades\Route;

Route::middleware('can:admin')->prefix('outlook')->name('outlook.')->group(function (): void {
    Route::get('/', [OutlookController::class, 'index'])->name('index');
    Route::post('/api/{action}', OutlookWorkspaceController::class)
        ->whereIn('action', ['records', 'context', 'associate', 'links', 'reminder', 'reminders', 'dismiss'])
        ->middleware('throttle:120,1,outlook-workspace')->name('workspace');
    Route::get('/api/{operation}', [OutlookController::class, 'execute'])
        ->whereIn('operation', OutlookRequest::READS)->middleware('throttle:120,1,outlook-read')->name('read');
    Route::post('/api/{operation}', [OutlookController::class, 'execute'])
        ->whereIn('operation', [...OutlookRequest::WRITES, 'availability', 'sync'])->middleware('throttle:30,1,outlook-write')->name('action');
});
