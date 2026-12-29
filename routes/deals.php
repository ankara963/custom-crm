<?php

use App\Http\Controllers\ContactController;
use App\Http\Controllers\ConversionController;
use App\Http\Controllers\DealController;
use App\Http\Middleware\CurrentGeneration;
use Illuminate\Support\Facades\Route;

Route::get('/leads/{lead}/conversion', [ConversionController::class, 'preview'])->name('leads.conversion');
Route::get('/contacts', [ContactController::class, 'index'])->name('contacts.index');
Route::get('/deals', [DealController::class, 'index'])->name('deals.index');

Route::middleware(CurrentGeneration::class)->group(function (): void {
    Route::post('/leads/{lead}/convert', [ConversionController::class, 'store'])->name('leads.convert');
    Route::patch('/contacts/{contact}', [ContactController::class, 'update'])->name('contacts.update');
    Route::post('/deals/{deal}/move', [DealController::class, 'move'])->name('deals.move');
});
