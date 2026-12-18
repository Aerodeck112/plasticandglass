<?php

namespace App\Http\Middleware;

use App\Platform\Security\Csp;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Global security headers + Content-Security-Policy (see App\Platform\Security\Csp).
 * Also marks every response for an authenticated user (and the whole /admin area) as `no-store`
 * so neither the browser cache, a proxy nor the PWA service worker can keep private pages.
 */
class SecurityHeaders
{
    public function __construct(protected Csp $csp) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Generate the nonce before any view renders so @vite / Livewire / Filament pick it up.
        $cspEnabled = (bool) config('platform.security.csp.enabled', true);

        if ($cspEnabled) {
            $this->csp->nonce();
        }

        /** @var Response $response */
        $response = $next($request);

        $headers = $response->headers;
        $admin = $this->csp->isAdminRequest($request);

        $headers->set('X-Content-Type-Options', 'nosniff');
        // A route may already have chosen its own (stricter) policy – e.g. the client portal sends `no-referrer`
        // because its URLs can carry access tokens. Never overwrite that.
        if (! $headers->has('Referrer-Policy')) {
            $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
        $headers->set('Permissions-Policy', 'accelerometer=(), camera=(self), geolocation=(self), gyroscope=(), magnetometer=(), microphone=(), payment=(), usb=(), browsing-topics=()');
        $headers->set('X-Frame-Options', $admin ? 'SAMEORIGIN' : 'DENY');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->set('Cross-Origin-Resource-Policy', 'same-origin');
        $headers->set('X-Permitted-Cross-Domain-Policies', 'none');
        $headers->remove('X-Powered-By');

        if (function_exists('header_remove') && ! headers_sent()) {
            @header_remove('X-Powered-By');
        }

        if ($request->isSecure()) {
            $maxAge = (int) config('platform.security.hsts_max_age', 15552000);

            if ($maxAge > 0) {
                $headers->set('Strict-Transport-Security', 'max-age='.$maxAge.'; includeSubDomains');
            }
        }

        if ($cspEnabled && ! $headers->has('Content-Security-Policy') && ! $headers->has('Content-Security-Policy-Report-Only')) {
            $headers->set($this->csp->headerName(), $this->csp->headerValue($request));
        }

        if ($this->isPrivate($request, $admin) && ! $response instanceof BinaryFileResponse && ! $response instanceof StreamedResponse) {
            $headers->set('Cache-Control', 'no-store, private');
            $headers->set('Pragma', 'no-cache');
        }

        return $response;
    }

    protected function isPrivate(Request $request, bool $admin): bool
    {
        if ($admin || $request->is('portal', 'portal/*', 'install', 'install/*', 'cron/*')) {
            return ! $request->is('admin/sw.js', 'admin/manifest.webmanifest');
        }

        try {
            return Auth::hasResolvedGuards() && Auth::check();
        } catch (\Throwable) {
            return false;
        }
    }
}
