<?php

use App\Http\Middleware\InstallerAccess;
use App\Platform\Http\Controllers\InstallController;
use App\Platform\Install\InstallState;
use Illuminate\Support\Facades\Route;

// Web installer (web middleware group). Every URL answers 404 once storage/app/installed.lock exists.
Route::prefix('install')->name('install.')->middleware([InstallerAccess::class, 'throttle:install'])->group(function (): void {
    $steps = implode('|', InstallState::STEPS);

    Route::get('/', [InstallController::class, 'index'])->name('index');
    Route::get('token', [InstallController::class, 'showToken'])->name('token');
    Route::post('token', [InstallController::class, 'verifyToken'])->name('token.verify');
    Route::post('mail/test', [InstallController::class, 'testMail'])->name('mail.test');
    Route::get('{step}', [InstallController::class, 'show'])->where('step', $steps)->name('step');
    Route::post('{step}', [InstallController::class, 'store'])->where('step', $steps)->name('store');
});
