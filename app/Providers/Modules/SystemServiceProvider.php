<?php

namespace App\Providers\Modules;

use App\Console\Commands\System\ApplyGdprRetention;
use App\Console\Commands\System\PurgeGdprExports;
use App\Http\Controllers\Gdpr\GdprExportDownloadController;
use App\Http\Controllers\Gdpr\GdprRequestController;
use App\Services\Analytics\EventRecorder;
use App\Services\Gdpr\ConsentRecorder;
use App\Services\System\DnsChecker;
use App\Services\System\LoginThrottle;
use App\Services\System\MailConfigurator;
use App\Services\System\NotificationRouter;
use App\Services\System\PasswordPolicy;
use Illuminate\Auth\Events\Attempting;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Throwable;

/**
 * System administration & GDPR module wiring:
 *
 *  - runtime mail configuration from settings (mailers `transactional` + `marketing`, safe `log` fall-back),
 *  - session lifetime / password policy from settings,
 *  - login lockout + audit of failed logins (auth event listeners),
 *  - public GDPR routes and the authorised export download route (web middleware),
 *  - console commands (retention, export purge).
 */
class SystemServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MailConfigurator::class);
        $this->app->singleton(NotificationRouter::class);
        $this->app->singleton(LoginThrottle::class);
        $this->app->bind(DnsChecker::class);
        $this->app->bind(ConsentRecorder::class);
        $this->app->bind(EventRecorder::class);
    }

    public function boot(): void
    {
        $this->applyRuntimeSettings();
        $this->registerAuthListeners();
        $this->registerRateLimiters();
        $this->registerRoutes();

        if ($this->app->runningInConsole()) {
            $this->commands([ApplyGdprRetention::class, PurgeGdprExports::class]);
        }
    }

    /**
     * Settings → config. Must never break the request (installer runs before the settings table exists).
     */
    protected function applyRuntimeSettings(): void
    {
        try {
            $this->app->make(MailConfigurator::class)->apply();

            $lifetime = (int) settings('security.session_lifetime_minutes', 0);

            if ($lifetime >= 5 && $lifetime <= 43200) {
                config(['session.lifetime' => $lifetime]);
            }
        } catch (Throwable $e) {
            report($e);
        }

        // Used by Filament's profile / reset-password pages and by our own user forms.
        Password::defaults(fn (): Password => PasswordPolicy::rule());
    }

    protected function registerAuthListeners(): void
    {
        Event::listen(Attempting::class, fn (Attempting $event) => $this->app->make(LoginThrottle::class)->handleAttempting($event));
        Event::listen(Failed::class, fn (Failed $event) => $this->app->make(LoginThrottle::class)->handleFailed($event));
        Event::listen(Login::class, fn (Login $event) => $this->app->make(LoginThrottle::class)->handleLogin($event));
    }

    protected function registerRateLimiters(): void
    {
        // Public GDPR form: few requests are legitimate; per IP.
        RateLimiter::for('gdpr-request', fn (Request $request) => [
            Limit::perMinute(3)->by('gdpr-min:'.$request->ip()),
            Limit::perHour(10)->by('gdpr-hour:'.$request->ip()),
        ]);

        RateLimiter::for('gdpr-verify', fn (Request $request) => Limit::perMinute(10)->by('gdpr-verify:'.$request->ip()));
    }

    /**
     * The route loader in bootstrap/app.php only loads fixed module files, so this module registers its
     * (few) routes here, inside the `web` middleware group.
     */
    protected function registerRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::middleware('web')->group(function (): void {
            Route::get('gdpr/cerere', [GdprRequestController::class, 'show'])->name('gdpr.request');
            Route::post('gdpr/cerere', [GdprRequestController::class, 'store'])->middleware('throttle:gdpr-request')->name('gdpr.request.store');
            Route::get('gdpr/verificare/{reference}/{token}', [GdprRequestController::class, 'verify'])
                ->where(['reference' => '[A-Za-z0-9\-]{5,32}', 'token' => '[a-f0-9]{64}'])
                ->middleware('throttle:gdpr-verify')
                ->name('gdpr.verify');

            Route::get('admin/gdpr/exports/{export}/download', GdprExportDownloadController::class)
                ->where('export', '[a-f0-9]{40}')
                ->name('gdpr.exports.download');
        });
    }
}
