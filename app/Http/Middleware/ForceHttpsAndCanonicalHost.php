<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Production only: redirect http → https (when APP_URL is https) and any non-canonical host
 * (e.g. www ↔ non-www) to the host of APP_URL. The canonical host is decided by APP_URL alone.
 */
class ForceHttpsAndCanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->environment('production') || $request->is('install', 'install/*', 'up')) {
            return $next($request);
        }

        $appUrl = parse_url((string) config('app.url'));
        $canonicalHost = strtolower((string) ($appUrl['host'] ?? ''));
        $wantsHttps = ($appUrl['scheme'] ?? '') === 'https' && config('platform.security.force_https', true);

        if ($canonicalHost === '' || in_array($canonicalHost, ['localhost', '127.0.0.1'], true)) {
            return $next($request);
        }

        $needsHttps = $wantsHttps && ! $request->isSecure();
        $needsHost = config('platform.security.canonical_host', true) && strtolower($request->getHost()) !== $canonicalHost;

        if (! $needsHttps && ! $needsHost) {
            return $next($request);
        }

        $scheme = $wantsHttps ? 'https' : $request->getScheme();
        $port = isset($appUrl['port']) ? ':'.$appUrl['port'] : '';
        $host = $needsHost ? $canonicalHost.$port : $request->getHttpHost();

        if ($needsHttps && ! $needsHost) {
            $host = $request->getHost().$port; // drop :80
        }

        $status = in_array($request->method(), ['GET', 'HEAD'], true) ? 301 : 308;

        return redirect()->to($scheme.'://'.$host.$request->getRequestUri(), $status);
    }
}
