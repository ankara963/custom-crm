<?php

use App\Http\Controllers\CommunicationPreviewController;
use App\Http\Middleware\CurrentGeneration;
use Illuminate\Support\Facades\Route;

Route::prefix('leads/{lead}/previews')->whereNumber('lead')->name('previews.')->group(function (): void {
    Route::get('/', [CommunicationPreviewController::class, 'show'])->name('show');
    Route::post('/{operation}', [CommunicationPreviewController::class, 'store'])
        ->whereIn('operation', ['start', 'end', 'cancel', 'finish', 'draft', 'send', 'reply'])
        ->middleware(CurrentGeneration::class)->name('store');
});
