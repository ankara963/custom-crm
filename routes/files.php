<?php

use App\Http\Controllers\ClientDocumentController;
use App\Http\Controllers\InvoicePdfController;
use App\Http\Controllers\SampleFileController;
use App\Http\Middleware\CurrentGeneration;
use Illuminate\Support\Facades\Route;

Route::get('/invoices/{invoice}/pdf', InvoicePdfController::class)->whereNumber('invoice')->name('invoices.pdf');
Route::prefix('contacts/{contact}/files/uploads')->whereNumber('document')->controller(ClientDocumentController::class)->group(function (): void {
    Route::get('/{document}/preview', 'show')->name('documents.preview');
    Route::get('/{document}/download', 'show')->name('documents.download');
    Route::middleware(CurrentGeneration::class)->group(function (): void {
        Route::post('/', 'store')->name('documents.store');
        Route::patch('/{document}', 'update')->name('documents.update');
        Route::patch('/{document}/evidence', 'update')->name('documents.evidence');
    });
});
Route::prefix('contacts/{contact}/files')->controller(SampleFileController::class)->group(function (): void {
    Route::get('/', 'index')->name('files.index');
    Route::get('/{file}/preview', 'preview')->whereNumber('file')->name('files.preview');
    Route::get('/{file}/download', 'download')->whereNumber('file')->name('files.download');
    Route::middleware(CurrentGeneration::class)->group(function (): void {
        Route::post('/', 'store')->name('files.store');
        Route::patch('/{file}', 'update')->whereNumber('file')->name('files.update');
        Route::delete('/{file}', 'destroy')->whereNumber('file')->name('files.destroy');
    });
});
