<?php

use App\Http\Middleware\CspAllowWasm;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\ForceHttpsAndCanonicalHost;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrustHosts;
use App\Http\Middleware\TrustProxies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Module route files (see CLAUDE.md, "Layout / module ownership").
            // install/platform first; site.php last because it holds the CMS catch-all.
            foreach (['install', 'platform', 'forms', 'portal', 'crm', 'growth', 'ai', 'site'] as $module) {
                $file = __DIR__."/../routes/{$module}.php";
                if (is_file($file)) {
                    Illuminate\Support\Facades\Route::middleware('web')->group($file);
                }
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // --- Platform security (owned by the Platform module) ---------------------------------
        // Proxies / hosts are read from config('platform.security.*') at request time.
        $middleware->replace(Illuminate\Http\Middleware\TrustProxies::class, TrustProxies::class);

        // Outermost: security headers + CSP nonce (also applied to maintenance / error responses).
        $middleware->prepend([SecurityHeaders::class, TrustHosts::class]);

        // Installer gate, then HTTPS + canonical host (production only).
        $middleware->append([EnsureInstalled::class, ForceHttpsAndCanonicalHost::class]);

        // Generous per-client ceiling for every web request; specific limiters (forms, login, api,
        // ai, portal, tracking) are attached per route by the owning module: ->middleware('throttle:forms').
        $middleware->web(append: ['throttle:global']);

        // Maintenance mode must not block the updater's step endpoint (it turns maintenance on itself),
        // the installer or the health endpoint. Laravel reads this list from the middleware, not from the down file.
        $middleware->preventRequestsDuringMaintenance(except: \App\Platform\Support\Maintenance::EXCEPT);

        // …and the admin sign-in page (narrowly: see the middleware), so a run can be resumed after a lost session.
        $middleware->replace(
            Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance::class,
            App\Http\Middleware\PreventRequestsDuringMaintenance::class,
        );

        // The maintenance bypass cookie is read before cookie decryption, so it must be sent in clear
        // (its value is an HMAC-signed expiry, not a secret).
        $middleware->encryptCookies(except: ['laravel_maintenance']);

        $middleware->alias(['csp.wasm' => CspAllowWasm::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

// Layout B (public files copied into public_html): the installer records the real public
// directory so CLI / cron resolve public_path() correctly. public/index.php sets it for web requests.
$publicPathFile = $app->storagePath('app/public-path.txt');

if (is_file($publicPathFile)) {
    $publicPath = trim((string) file_get_contents($publicPathFile));

    if ($publicPath !== '' && is_dir($publicPath)) {
        $app->usePublicPath($publicPath);
    }
}

return $app;
