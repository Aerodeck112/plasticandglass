<?php

namespace App\Providers\Modules;

use App\Services\Forms\Console\PurgeTempUploadsCommand;
use App\Services\Forms\FormRepository;
use App\Services\Portal\Console\PurgePortalTokensCommand;
use App\Services\Portal\Http\EnsurePortalSession;
use App\Services\Portal\Http\PortalHeaders;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Public forms + client portal: bindings, rate limiters, commands, route middleware aliases.
 */
class FormsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(FormRepository::class);
    }

    public function boot(): void
    {
        $this->commands(array_values(array_filter([PurgeTempUploadsCommand::class, PurgePortalTokensCommand::class], 'class_exists')));

        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('portal.auth', EnsurePortalSession::class);
        $router->aliasMiddleware('portal.headers', PortalHeaders::class);

        $rate = fn (string $key, int $default): int => max(1, (int) config('platform.security.rate.'.$key, $default));

        // Own limiters (uploads arrive in bursts: one request per photo).
        RateLimiter::for('forms-upload', fn (Request $request) => Limit::perMinute(60)->by('forms-upload:'.$request->ip()));
        RateLimiter::for('forms-check', fn (Request $request) => Limit::perMinute(10)->by('forms-check:'.$request->ip()));
        RateLimiter::for('portal-link', fn (Request $request) => [
            Limit::perMinute(3)->by('portal-link:'.$request->ip()),
            Limit::perHour(10)->by('portal-link-h:'.$request->ip()),
        ]);

        // `forms` / `portal` belong to the Platform module; define them only when it has not (providers boot alphabetically).
        $this->app->booted(function () use ($rate): void {
            if (RateLimiter::limiter('forms') === null) {
                RateLimiter::for('forms', fn (Request $request) => Limit::perMinute($rate('forms', 6))->by('forms:'.$request->ip()));
            }

            if (RateLimiter::limiter('portal') === null) {
                RateLimiter::for('portal', fn (Request $request) => Limit::perMinute($rate('portal', 30))->by('portal:'.$request->ip()));
            }
        });
    }
}
