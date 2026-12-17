<?php

use App\Platform\Http\Controllers\BackupDownloadController;
use App\Platform\Http\Controllers\CronController;
use App\Platform\Http\Controllers\PwaController;
use App\Platform\Http\Controllers\UpdateStepController;
use Filament\Http\Middleware\Authenticate as FilamentAuthenticate;
use Illuminate\Support\Facades\Route;

// Platform module routes (web middleware group).

// Web-cron fallback for hosts without CLI cron. The secret is checked against its stored hash.
Route::match(['get', 'post'], 'cron/{secret}', CronController::class)
    ->where('secret', '[A-Za-z0-9]{32,96}')
    ->middleware('throttle:cron')
    ->withoutMiddleware(['throttle:global'])
    ->name('platform.cron');

// Admin PWA: manifest + service worker (scope /admin). Both are public, static-like documents.
Route::get('admin/manifest.webmanifest', [PwaController::class, 'manifest'])->name('platform.pwa.manifest');
Route::get('admin/sw.js', [PwaController::class, 'serviceWorker'])->name('platform.pwa.sw');

// Authorised admin endpoints.
Route::middleware([FilamentAuthenticate::class])->prefix('admin/platform')->name('platform.')->group(function (): void {
    Route::get('backups/{backup}/download', BackupDownloadController::class)->whereNumber('backup')->name('backups.download');
    Route::post('update/step', [UpdateStepController::class, 'step'])->name('update.step');
    Route::get('update/status', [UpdateStepController::class, 'status'])->name('update.status');
});

// The /storage/{path} fallback (hosts without symlink()) is registered by PlatformServiceProvider after boot,
// because it has to coexist with the framework's signed local-disk route on the same URI.
