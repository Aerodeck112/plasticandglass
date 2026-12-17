<?php

namespace App\Services\Seo\Http;

use App\Services\Seo\LegacyRedirector;
use App\Services\Seo\SeoUrls;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Global middleware (registered by SeoServiceProvider, runs before routing):
 *  - 301/302 redirects and 410 responses for legacy URLs (LegacyRedirector), GET/HEAD only, never for
 *    /admin, /install, /api (and asset/system prefixes);
 *  - upper-case path variants that would otherwise be a 404 are redirected to their lower-case form.
 *
 * Host (www → non-www), HTTPS and trailing-slash canonicalisation are NOT done here: see docs/SEO_REPORT.md
 * (Platform canonical-host middleware + public/.htaccess).
 */
class HandleRedirects
{
    public function __construct(protected LegacyRedirector $redirector) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->method(), ['GET', 'HEAD'], true) || $this->redirector->isExcluded($request)) {
            return $next($request);
        }

        try {
            $resolution = $this->redirector->resolve($request);
        } catch (Throwable $exception) {
            report($exception);
            $resolution = null;
        }

        if ($resolution !== null) {
            rescue(fn () => $resolution['redirect']?->registerHit(), null, false);

            if ($resolution['status'] === 410) {
                return $this->gone();
            }

            return redirect()->to((string) $resolution['target'], $resolution['status']);
        }

        $response = $next($request);

        // Defence in depth: a stored redirect the resolver refused (foreign host, loop) must not be issued by a
        // later fallback (the CMS catch-all also reads the `redirects` table).
        if ($response->isRedirection() && $this->redirector->isRefusedStoredRedirect($request, (string) $response->headers->get('Location'))) {
            abort(404);
        }

        if ($response->getStatusCode() === 404) {
            $path = '/'.ltrim($request->path(), '/');
            $lower = SeoUrls::normalizePath($path);

            if ($lower !== $path && $lower !== rtrim($path, '/') && preg_match('/[A-Z]/', $path)) {
                return redirect()->to($lower, 301);
            }
        }

        return $response;
    }

    protected function gone(): Response
    {
        $content = view()->exists('errors.410')
            ? view('errors.410')->render()
            : '<!doctype html><html lang="ro"><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>'
                .e(__('seo.gone.title')).'</title></head><body><h1>'.e(__('seo.gone.title')).'</h1><p>'.e(__('seo.gone.text'))
                .' <a href="/">'.e(__('seo.gone.home')).'</a></p></body></html>';

        return response($content, 410, ['X-Robots-Tag' => 'noindex']);
    }
}
