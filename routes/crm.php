<?php

use App\Http\Controllers\Crm\AttachmentController;
use App\Http\Controllers\Crm\ClaimExportController;
use App\Http\Controllers\Crm\DocumentController;
use App\Http\Controllers\Crm\PublicQuoteController;
use Filament\Http\Middleware\Authenticate;
use Illuminate\Support\Facades\Route;

// crm module routes (web middleware).

// --- Back office: private files & generated documents (panel session + permission re-check in every controller) ---
Route::middleware(['panel:admin', Authenticate::class])->prefix('admin/_crm')->name('crm.')->group(function (): void {
    Route::get('attachments/{attachment}', [AttachmentController::class, 'download'])->whereNumber('attachment')->name('attachments.download');
    Route::get('attachments/{attachment}/thumbnail', [AttachmentController::class, 'thumbnail'])->whereNumber('attachment')->name('attachments.thumbnail');
    Route::get('quotes/{quote}/pdf', [DocumentController::class, 'quotePdf'])->whereNumber('quote')->name('quotes.pdf');
    Route::get('work-orders/{workOrder}/pdf', [DocumentController::class, 'workOrderPdf'])->whereNumber('workOrder')->name('work-orders.pdf');
    Route::get('claims/{claim}/export', ClaimExportController::class)->whereNumber('claim')->name('claims.export');
});

// --- Public: online quote acceptance (token looked up only by its sha256 hash; throttled; noindex) ---
Route::middleware('throttle:crm-public-quote')->where(['token' => '[A-Za-z0-9]{32,128}'])->group(function (): void {
    Route::get('oferta/{token}', [PublicQuoteController::class, 'show'])->name('crm.quote.public');
    Route::post('oferta/{token}/accept', [PublicQuoteController::class, 'accept'])->name('crm.quote.accept');
    Route::post('oferta/{token}/refuz', [PublicQuoteController::class, 'reject'])->name('crm.quote.reject');
});
