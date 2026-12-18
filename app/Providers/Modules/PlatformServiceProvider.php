<?php

namespace App\Providers\Modules;

use App\Platform\Backup\BackupManager;
use App\Platform\Cron\CronRecorder;
use App\Platform\Install\InstallState;
use App\Platform\Security\Csp;
use App\Platform\Security\UploadInspector;
use App\Platform\Support\Maintenance;
use App\Platform\Update\Updater;
use App\Services\Portal\PortalAuth;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Event;
use App\Platform\Http\Controllers\StorageFallbackController;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

/**
 * Platform module wiring: installer state, security (CSP nonce, cookies, rate limiters), cron
 * recording, backups disk, PWA + version render hooks for the Filament panel, console commands.
 *
 * Named rate limiters for every module (attach with ->middleware('throttle:<name>')):
 *   global, forms, login, api, ai, portal, tracking   (+ install, cron used internally)
 */
class PlatformServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        require_once app_path('Platform/helpers.php');

        $this->app->scoped(Csp::class);
        $this->app->singleton(InstallState::class);
        $this->app->singleton(CronRecorder::class);
        $this->app->singleton(BackupManager::class);
        $this->app->singleton(Updater::class);
        $this->app->bind(UploadInspector::class);
    }

    public function boot(): void
    {
        $this->configureRuntime();
        $this->registerRateLimiters();
        $this->registerSchedulerRecording();
        $this->registerMaintenanceSignIn();
        $this->registerPanelHooks();

        $this->commands($this->discoverCommands());

        // Registered last so it replaces the framework's GET /storage/{path} route (signed private
        // downloads keep working: the controller delegates to it when a signature is present).
        $this->app->booted(function (): void {
            if ($this->app->routesAreCached()) {
                return;
            }

            Route::middleware('web')->get('storage/{path}', StorageFallbackController::class)
                ->where('path', '.*')->withoutMiddleware(['throttle:global'])->name('platform.storage');
        });
    }

    protected function configureRuntime(): void
    {
        // Dedicated disk for backup archives (storage/app/backups – outside the public and private disks).
        config(['filesystems.disks.backups' => [
            'driver' => 'local',
            'root' => config('platform.backup.directory'),
            'visibility' => 'private',
            'serve' => false,
            'throw' => false,
        ]]);

        // Cookie hardening. HttpOnly + SameSite=Lax always; Secure and the __Host- prefix when the
        // site is served over HTTPS in production (the prefix requires Secure, Path=/ and no Domain).
        config(['session.http_only' => true]);

        if (! in_array(config('session.same_site'), ['lax', 'strict'], true)) {
            config(['session.same_site' => 'lax']);
        }

        if ($this->app->environment('production') && str_starts_with((string) config('app.url'), 'https://')) {
            config(['session.secure' => true]);

            $domain = config('session.domain');
            $name = (string) config('session.cookie');

            if (($domain === null || $domain === '' || $domain === 'null') && config('session.path', '/') === '/' && ! str_starts_with($name, '__Host-')) {
                config(['session.cookie' => '__Host-'.$name]);
            }
        }

        // Never leak stack traces in production, whatever .env says.
        if ($this->app->environment('production') && config('app.debug') && ! $this->app->runningInConsole()) {
            config(['app.debug' => false]);
        }
    }

    protected function registerRateLimiters(): void
    {
        $rate = fn (string $name, int $default): int => max(1, (int) config('platform.security.rate.'.$name, $default));
        $client = fn (Request $request): string => (string) ($request->user()?->getAuthIdentifier() ?: $request->ip());
        $tooMany = fn (Request $request, array $headers) => response()->json(['message' => __('platform.throttle.message')], 429, $headers);

        RateLimiter::for('global', fn (Request $request) => Limit::perMinute($rate('global', 600))->by('global:'.$client($request)));

        // Public forms: per minute + per hour, by IP.
        RateLimiter::for('forms', fn (Request $request) => [
            Limit::perMinute($rate('forms', 6))->by('forms:m:'.$request->ip()),
            Limit::perHour($rate('forms', 6) * 10)->by('forms:h:'.$request->ip()),
        ]);

        // Login attempts: by e-mail + IP and by IP alone.
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute($rate('login', 5))->by('login:'.Str::lower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute($rate('login', 5) * 4)->by('login:ip:'.$request->ip()),
        ]);

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute($rate('api', 60))->by('api:'.$client($request))->response($tooMany));

        RateLimiter::for('ai', fn (Request $request) => [
            Limit::perMinute($rate('ai', 12))->by('ai:m:'.$client($request))->response($tooMany),
            Limit::perHour($rate('ai', 12) * 10)->by('ai:h:'.$client($request))->response($tooMany),
        ]);

        // Client portal: sign-in page, magic-link exchange and link requests stay strictly limited per IP
        // (token guessing); a signed-in customer browses on a larger budget keyed by the portal session's
        // access token, so several customers behind one NAT address do not exhaust each other's limit.
        RateLimiter::for('portal', function (Request $request) use ($rate) {
            $state = $request->hasSession() ? $request->session()->get(PortalAuth::SESSION_KEY) : null;

            if (is_array($state) && ! empty($state['token_id']) && ! empty($state['customer_id'])
                && ! $request->routeIs('portal.login', 'portal.access', 'portal.link.request')) {
                return Limit::perMinute($rate('portal_session', 120))->by('portal:session:'.(int) $state['token_id']);
            }

            return Limit::perMinute($rate('portal', 30))->by('portal:'.$request->ip());
        });

        RateLimiter::for('tracking', fn (Request $request) => Limit::perMinute($rate('tracking', 120))->by('tracking:'.$request->ip())->response(fn () => response()->noContent(429)));

        RateLimiter::for('install', fn (Request $request) => Limit::perMinute($rate('install', 30))->by('install:'.$request->ip()));

        RateLimiter::for('cron', fn (Request $request) => Limit::perMinute($rate('cron', 4))->by('cron:'.$request->ip()));
    }

    protected function registerSchedulerRecording(): void
    {
        Event::listen(ScheduledTaskStarting::class, fn (ScheduledTaskStarting $event) => $this->app->make(CronRecorder::class)->starting($event));
        Event::listen(ScheduledTaskFinished::class, fn (ScheduledTaskFinished $event) => $this->app->make(CronRecorder::class)->finished($event));
        Event::listen(ScheduledTaskFailed::class, fn (ScheduledTaskFailed $event) => $this->app->make(CronRecorder::class)->failed($event));
    }

    /**
     * An operator who signs in while the site is in maintenance (update / restore in progress, session
     * lost) receives the bypass cookie, so the panel – in particular "Actualizări" – opens and the run
     * can be resumed. Users without an operator permission stay behind the 503 page.
     */
    protected function registerMaintenanceSignIn(): void
    {
        Event::listen(Login::class, function (Login $event): void {
            $maintenance = $this->app->make(Maintenance::class);
            $secret = $maintenance->secret();

            if ($secret === null || ! method_exists($event->user, 'can')) {
                return;
            }

            foreach (Maintenance::OPERATOR_PERMISSIONS as $permission) {
                if ($event->user->can($permission)) {
                    Cookie::queue($maintenance->bypassCookie($secret));
                    audit('maintenance.operator_signed_in', $event->user);

                    return;
                }
            }
        });
    }

    protected function registerPanelHooks(): void
    {
        if (! class_exists(FilamentView::class)) {
            return;
        }

        FilamentView::registerRenderHook(PanelsRenderHook::HEAD_END, fn (): string => view('filament.platform.pwa-head')->render());
        FilamentView::registerRenderHook(PanelsRenderHook::BODY_END, fn (): string => view('filament.platform.pwa-register')->render());
        FilamentView::registerRenderHook(PanelsRenderHook::FOOTER, fn (): string => view('filament.platform.version-footer')->render());
    }

    /**
     * @return list<class-string>
     */
    protected function discoverCommands(): array
    {
        $commands = [];

        foreach (glob(app_path('Console/Commands/Platform/*.php')) ?: [] as $file) {
            $commands[] = 'App\\Console\\Commands\\Platform\\'.basename($file, '.php');
        }

        return $commands;
    }
}
