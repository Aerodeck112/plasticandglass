<?php

namespace App\Services\Seo\Http;

use App\Services\Seo\Attribution;
use App\Services\Seo\LegacyRedirector;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `web` group middleware (appended by SeoServiceProvider, so it runs after the session starts): remembers the
 * first/last marketing touch of a visit in the server-side session. Public HTML page views only.
 */
class CaptureAttribution
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && ! $request->ajax() && ! $request->expectsJson()
            && ! app(LegacyRedirector::class)->isExcluded($request)
            && ! preg_match('/\.(xml|txt|json|js|css|png|jpe?g|webp|avif|svg|ico|woff2?)$/i', $request->path())) {
            Attribution::capture($request);
        }

        return $next($request);
    }
}
