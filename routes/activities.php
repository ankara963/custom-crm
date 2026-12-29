<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\ActivityQueueController;
use App\Http\Controllers\LiveCallController;
use App\Http\Middleware\CurrentGeneration;
use Illuminate\Support\Facades\Route;

Route::get('/calls', ActivityQueueController::class)->name('calls.index');
Route::get('/tasks', ActivityQueueController::class)->name('tasks.index');

Route::prefix('leads/{lead}')->middleware(CurrentGeneration::class)->group(function (): void {
    Route::post('/interactions', [ActivityController::class, 'log'])->name('interactions.store');
    Route::post('/tasks', [ActivityController::class, 'schedule'])->name('tasks.store');
    Route::post('/tasks/{task}/{action}', [ActivityController::class, 'change'])
        ->whereIn('action', ['reschedule', 'cancel', 'complete', 'reassign'])->whereNumber('task')->name('tasks.change');
});

// Live calls reserve a receipt before crossing the provider boundary. Do not
// wrap network I/O in the transaction used by CurrentGeneration.
Route::post('/leads/{lead}/calls', [LiveCallController::class, 'start'])->whereNumber('lead')->name('calls.start');
Route::prefix('calls/{call}')->whereNumber('call')->group(function (): void {
    Route::get('/', [LiveCallController::class, 'show'])->name('calls.show');
    Route::post('/end', [LiveCallController::class, 'end'])->name('calls.end');
    Route::post('/follow-up', [LiveCallController::class, 'followUp'])->name('calls.follow-up');
});
