<?php

use App\Http\Controllers\OutlookController;
use App\Http\Requests\OutlookRequest;
use Illuminate\Support\Facades\Route;

Route::middleware('can:admin')->prefix('outlook')->name('outlook.')->group(function (): void {
    Route::get('/', [OutlookController::class, 'index'])->name('index');
    Route::get('/api/{operation}', [OutlookController::class, 'execute'])
        ->whereIn('operation', OutlookRequest::READS)->middleware('throttle:120,1,outlook-read')->name('read');
    Route::post('/api/{operation}', [OutlookController::class, 'execute'])
        ->whereIn('operation', [...OutlookRequest::WRITES, 'availability', 'sync'])->middleware('throttle:30,1,outlook-write')->name('action');
});
