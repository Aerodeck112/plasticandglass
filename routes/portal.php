<?php

use App\Http\Controllers\Portal\AccessController;
use App\Http\Controllers\Portal\AppointmentController;
use App\Http\Controllers\Portal\DashboardController;
use App\Http\Controllers\Portal\DocumentController;
use App\Http\Controllers\Portal\MessageController;
use App\Http\Controllers\Portal\PrivacyController;
use App\Http\Controllers\Portal\QuoteController;
use App\Http\Controllers\Portal\RequestController;
use App\Http\Controllers\Portal\WorkOrderController;
use Illuminate\Support\Facades\Route;

// portal module routes (web middleware). Every response: noindex, no-store, Referrer-Policy no-referrer.
Route::prefix('portal')->name('portal.')->middleware(['portal.headers', 'throttle:portal'])->group(function (): void {
    // --- Access (no session yet) ---
    Route::get('/autentificare', [AccessController::class, 'login'])->name('login');
    Route::post('/link-de-acces', [AccessController::class, 'requestLink'])->middleware('throttle:portal-link')->name('link.request');
    Route::get('/acces/{token}', [AccessController::class, 'exchange'])->where('token', '[A-Za-z0-9]{32,128}')->name('access');
    Route::post('/iesire', [AccessController::class, 'logout'])->name('logout');

    // --- Customer area (session bound to one customer; every query is scoped to that customer) ---
    Route::middleware('portal.auth')->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');

        Route::get('/solicitari/{lead}', [RequestController::class, 'show'])->whereNumber('lead')->name('requests.show');
        Route::post('/solicitari/{lead}/documente', [RequestController::class, 'upload'])->whereNumber('lead')->name('requests.upload');

        Route::get('/oferte/{quote}', [QuoteController::class, 'show'])->whereNumber('quote')->name('quotes.show');
        Route::get('/oferte/{quote}/pdf', [QuoteController::class, 'pdf'])->whereNumber('quote')->name('quotes.pdf');
        Route::post('/oferte/{quote}/accept', [QuoteController::class, 'accept'])->whereNumber('quote')->name('quotes.accept');
        Route::post('/oferte/{quote}/refuz', [QuoteController::class, 'reject'])->whereNumber('quote')->name('quotes.reject');

        Route::get('/lucrari/{workOrder}', [WorkOrderController::class, 'show'])->whereNumber('workOrder')->name('work-orders.show');

        Route::get('/programari', [AppointmentController::class, 'index'])->name('appointments.index');
        Route::post('/programari/{appointment}/reprogramare', [AppointmentController::class, 'reschedule'])->whereNumber('appointment')->name('appointments.reschedule');

        Route::get('/mesaje', [MessageController::class, 'index'])->name('messages.index');
        Route::post('/mesaje', [MessageController::class, 'store'])->name('messages.store');

        Route::get('/documente', [DocumentController::class, 'index'])->name('documents.index');
        Route::get('/documente/{attachment}', [DocumentController::class, 'download'])->whereNumber('attachment')->name('documents.download');

        Route::get('/confidentialitate', [PrivacyController::class, 'index'])->name('privacy.index');
        Route::post('/confidentialitate', [PrivacyController::class, 'store'])->name('privacy.store');
    });
});
