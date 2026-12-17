<?php

use App\Http\Controllers\Forms\FormPageController;
use App\Http\Controllers\Forms\FormSubmitController;
use App\Http\Controllers\Forms\UploadController;
use App\Services\Forms\FormCatalog;
use Illuminate\Support\Facades\Route;

// forms module routes (web middleware). Loaded before site.php, so these paths win over the CMS catch-all.

// Stand-alone pages of the three main forms.
Route::get('/cerere-oferta', [FormPageController::class, 'show'])->defaults('form', FormCatalog::QUOTE)->name('forms.quote');
Route::get('/reparatii-prin-asigurare/solicitare', [FormPageController::class, 'show'])->defaults('form', FormCatalog::CLAIM)->name('forms.claim');
Route::get('/programari', [FormPageController::class, 'show'])->defaults('form', FormCatalog::APPOINTMENT)->name('forms.appointment');

// Thank-you page (PRG target). Reads the request number from the session – nothing personal in the URL.
Route::get('/solicitare-trimisa', [FormPageController::class, 'thanks'])->name('forms.thanks');

Route::prefix('formulare/{form}')->where(['form' => '[a-z0-9][a-z0-9-]{0,62}'])->group(function (): void {
    Route::post('/', [FormSubmitController::class, 'store'])->middleware('throttle:forms')->name('forms.submit');
    Route::post('/verifica-numar', [FormSubmitController::class, 'plateCheck'])->middleware('throttle:forms-check')->name('forms.plate-check');

    Route::middleware('throttle:forms-upload')->where(['upload' => '[a-f0-9]{32}'])->group(function (): void {
        Route::post('/incarcari', [UploadController::class, 'store'])->name('forms.uploads.store');
        Route::post('/incarcari/ordine', [UploadController::class, 'order'])->name('forms.uploads.order');
        Route::delete('/incarcari/{upload}', [UploadController::class, 'destroy'])->name('forms.uploads.destroy');
        Route::post('/incarcari/{upload}/sterge', [UploadController::class, 'destroy'])->name('forms.uploads.remove');
    });
});
