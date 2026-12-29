<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\ActivityQueueController;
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
