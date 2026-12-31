<?php

use App\Http\Controllers\CatalogController;
use App\Http\Controllers\DemoResetController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\LeadIntakeController;
use App\Http\Controllers\LeadListController;
use App\Http\Controllers\LiveCallController;
use App\Http\Controllers\PersonalViewController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Middleware\ActiveStaff;
use App\Http\Middleware\CurrentGeneration;
use App\Support\LeadIntake;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/calls', [LiveCallController::class, 'webhook'])
    ->withoutMiddleware(PreventRequestForgery::class)->middleware('throttle:120,1')->name('calls.webhook');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->name('login.store');
});
Route::post('/logout', [SessionController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware(['auth', ActiveStaff::class])->group(function (): void {
    require __DIR__.'/activities.php';
    require __DIR__.'/deals.php';
    require __DIR__.'/quotes.php';
    require __DIR__.'/billing.php';
    require __DIR__.'/files.php';
    require __DIR__.'/previews.php';
    require __DIR__.'/outlook.php';
    Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->whereNumber('invoice')->name('invoices.show');
    Route::get('/deals/{deal}/billing', [InvoiceController::class, 'terms'])->whereNumber('deal')->name('deals.billing');
    Route::get('/deals/{deal}', [WorkspaceController::class, 'deal'])->whereNumber('deal')->name('deals.show');
    Route::get('/', [WorkspaceController::class, 'home'])->name('home');
    Route::get('/reports', ReportController::class)->middleware('can:admin')->name('reports.index');
    Route::get('/search', SearchController::class)->name('search');
    Route::get('/leads', [LeadListController::class, 'index'])->name('leads.index');
    Route::get('/leads/matches', [LeadController::class, 'matches'])->name('leads.matches');
    Route::get('/leads/{lead}', [WorkspaceController::class, 'lead'])->whereNumber('lead')->name('leads.show');
    Route::middleware('can:admin')->prefix('leads/{lead}/intake')->whereNumber('lead')->group(function (): void {
        Route::get('/', [LeadIntakeController::class, 'show'])->name('leads.intake.show');
        Route::get('/{document}', [LeadIntakeController::class, 'download'])->whereIn('document', LeadIntake::DOCUMENTS)->name('leads.intake.download');
    });
    Route::get('/contacts/{contact}', [WorkspaceController::class, 'contact'])->name('contacts.show');
    Route::get('/brokers', [WorkspaceController::class, 'brokers'])->name('brokers.index');
    Route::get('/brokers/{broker}', [WorkspaceController::class, 'broker'])->name('brokers.show');
    Route::get('/setup', [CatalogController::class, 'index'])->middleware('can:admin')->name('setup');

    Route::middleware(CurrentGeneration::class)->group(function (): void {
        Route::post('/leads', [LeadController::class, 'store'])->name('leads.store');
        Route::patch('/leads/{lead}', [LeadController::class, 'update'])->name('leads.update');
        Route::patch('/leads/{lead}/owner', [LeadController::class, 'reassign'])->name('leads.owner');
        Route::post('/leads/{lead}/park', [LeadController::class, 'park'])->name('leads.park');
        Route::post('/leads/{lead}/restore', [LeadController::class, 'restore'])->name('leads.restore');
        Route::post('/views', [PersonalViewController::class, 'store'])->name('views.store');
        Route::patch('/views/{view}', [PersonalViewController::class, 'update'])->name('views.update');
        Route::delete('/views/{view}', [PersonalViewController::class, 'destroy'])->name('views.destroy');
    });
    Route::middleware(['can:admin', CurrentGeneration::class])->prefix('setup')->group(function (): void {
        Route::post('/reset', [DemoResetController::class, 'store'])->name('demo.reset');
        Route::post('/{directory}', [CatalogController::class, 'store'])->whereIn('directory', ['brokers', 'services'])->name('catalog.store');
        Route::patch('/{directory}/{id}', [CatalogController::class, 'update'])->whereIn('directory', ['brokers', 'services'])->whereNumber('id')->name('catalog.update');
    });
});
