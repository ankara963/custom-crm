<?php

use App\Http\Controllers\QuoteController;
use App\Http\Middleware\CurrentGeneration;
use Illuminate\Support\Facades\Route;

Route::get('/quotes', [QuoteController::class, 'index'])->name('quotes.index');
Route::get('/quotes/{quote}', [QuoteController::class, 'show'])->whereNumber('quote')->name('quotes.show');
Route::get('/quotes/{quote}/preview', [QuoteController::class, 'preview'])->whereNumber('quote')->name('quotes.preview');
Route::get('/deals/{deal}/quote', [QuoteController::class, 'edit'])->whereNumber('deal')->name('quotes.edit');
Route::middleware(CurrentGeneration::class)->group(function (): void {
    Route::post('/deals/{deal}/quotes', [QuoteController::class, 'store'])->whereNumber('deal')->name('quotes.store');
    Route::patch('/quotes/{quote}', [QuoteController::class, 'update'])->whereNumber('quote')->name('quotes.update');
    Route::post('/quotes/{quote}/give', [QuoteController::class, 'give'])->whereNumber('quote')->name('quotes.give');
});
