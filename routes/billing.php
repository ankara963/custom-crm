<?php

use App\Http\Controllers\BillingController;
use App\Http\Middleware\CurrentGeneration;
use Illuminate\Support\Facades\Route;

Route::middleware(CurrentGeneration::class)->prefix('deals/{deal}')->name('billing.')->group(function (): void {
    Route::post('/signature', BillingController::class)->whereNumber('deal')->name('signature');
    Route::post('/receipts', BillingController::class)->whereNumber('deal')->name('receipts');
    Route::post('/complete', BillingController::class)->whereNumber('deal')->name('complete');
});
