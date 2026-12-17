<?php

use App\Http\Controllers\Growth\EmailEventWebhookController;
use App\Http\Controllers\Growth\TrackingController;
use App\Http\Controllers\Growth\UnsubscribeController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;

// Growth module routes (web middleware): public e-mail marketing endpoints. All are token- or signature-bound.

$csrf = [PreventRequestForgery::class, ValidateCsrfToken::class, VerifyCsrfToken::class];

Route::prefix('dezabonare')->name('growth.unsubscribe.')->middleware('throttle:60,1')->group(function () use ($csrf): void {
    Route::get('{token}', [UnsubscribeController::class, 'show'])->name('show');
    Route::post('{token}', [UnsubscribeController::class, 'confirm'])->name('confirm');
    // RFC 8058 one-click: mail providers POST without a session, so no CSRF token – the secret token in the URL authorises it.
    Route::post('{token}/one-click', [UnsubscribeController::class, 'oneClick'])->name('one-click')->withoutMiddleware($csrf);
});

Route::prefix('e')->name('growth.track.')->middleware('throttle:240,1')->group(function (): void {
    Route::get('o/{token}.gif', [TrackingController::class, 'open'])->name('open');
    Route::get('c/{token}', [TrackingController::class, 'click'])->name('click');
});

// Provider webhook (bounces / complaints): HMAC signature with the shared secret from settings.
Route::post('webhooks/email-events', EmailEventWebhookController::class)
    ->name('growth.webhooks.email-events')
    ->middleware('throttle:120,1')
    ->withoutMiddleware($csrf);
