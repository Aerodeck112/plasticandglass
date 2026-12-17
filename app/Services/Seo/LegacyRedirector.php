<?php

namespace App\Services\Seo;

use App\Models\Redirect;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Resolves legacy (WordPress) URLs to their new location.
 *
 * Sources, in order:
 *  1. rows of the `redirects` table (managed in the admin; exact path match, hit counter),
 *  2. built-in rules for the old site: query-string permalinks (?p=, ?page_id=, ?attachment_id=), pattern redirects
 *     (gallery pagination, attachment pages) and "410 Gone" patterns (wp-admin, feeds, REST API, old CRM/PWA files).
 *
 * A resolution is ['status' => 301|302|410, 'target' => ?string, 'redirect' => ?Redirect]. Targets are validated
 * against open redirects: only same-site paths or absolute URLs on the application's own host(s) are accepted.
 */
class LegacyRedirector
{
    public const CACHE_KEY = 'seo.redirects.paths';

    /** Never touched by the redirect layer. */
    public const EXCLUDED_PREFIXES = ['admin', 'install', 'api', 'livewire', 'filament', 'storage', 'build', 'up', 'pg'];

    /** WordPress short permalinks (?p= / ?page_id=) of the old site → new path. */
    public const WP_POST_IDS = [
        525 => '/', 13 => '/despre-noi', 12 => '/servicii', 27 => '/contact', 640 => '/galerie-foto',
        775 => '/servicii/vopsitorie-auto', 776 => '/servicii/constatare-auto', 777 => '/servicii/tinichigerie-auto',
        778 => '/servicii/inlocuire-parbrize', 779 => '/servicii/reparatii-bare-protectie', 780 => '/dosare-de-dauna',
        1172 => '/reparatii-prin-asigurare', 1177 => '/cerere-oferta',
    ];

    /** Regex (on the normalised lower-case path) → new path. */
    public const PATTERN_REDIRECTS = [
        '#^/galerie/page/\d+$#' => '/galerie-foto',
        '#^/service-auto-targu-mures/[^/]+$#' => '/galerie-foto',
    ];

    /** Regex (on the normalised lower-case path) → 410 Gone. */
    public const GONE_PATTERNS = [
        '#^/glass(/.*)?$#',
        '#^/wp-(json|content|includes|admin)(/.*)?$#',
        '#^/wp-[a-z\-]+\.php$#',
        '#^/xmlrpc\.php$#',
        '#^/author/[^/]+$#',
        '#^/category/[^/]+$#',
        '#^(/.+)?/feed$#',
        '#^/feed(/.*)?$#',
        '#^/comments/feed$#',
        '#^/crm(-manifest\.json|-sw\.js)?$#',
        '#^/plasticglassvitim$#',
    ];

    public static function flush(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable) {
            // cache not available
        }
    }

    public function isExcluded(Request $request): bool
    {
        $path = trim(Str::lower($request->path()), '/');

        foreach (self::EXCLUDED_PREFIXES as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{status: int, target: ?string, redirect: ?Redirect}|null
     */
    public function resolve(Request $request): ?array
    {
        if (! in_array($request->method(), ['GET', 'HEAD'], true) || $this->isExcluded($request)) {
            return null;
        }

        $rawPath = '/'.ltrim($request->path(), '/');
        $path = Redirect::normalizePath($rawPath);

        // 1. Database redirects (exact path, then its lower-case form).
        foreach (array_unique([$path, Str::lower($path)]) as $candidate) {
            if (! $this->hasRedirectFor($candidate)) {
                continue;
            }

            $redirect = rescue(fn () => Redirect::findForPath($candidate), null, false);

            if ($redirect === null) {
                continue;
            }

            if ((int) $redirect->status_code === 410) {
                return ['status' => 410, 'target' => null, 'redirect' => $redirect];
            }

            $target = $this->safeTarget((string) $redirect->to_url);

            // Loop guard: a redirect whose target is the requested path itself is ignored.
            if ($target !== null && ! $this->pointsToSelf($target, $path)) {
                return [
                    'status' => in_array((int) $redirect->status_code, [301, 302, 307, 308], true) ? (int) $redirect->status_code : 301,
                    'target' => $this->withQuery($target, $request),
                    'redirect' => $redirect,
                ];
            }
        }

        $lower = SeoUrls::normalizePath($rawPath);

        // 2. WordPress query-string permalinks on the home URL.
        if ($lower === '/') {
            $target = $this->wordPressQueryTarget($request);

            if ($target !== null) {
                return ['status' => 301, 'target' => $target, 'redirect' => null];
            }

            return null;
        }

        // 3. Pattern redirects and gone patterns of the legacy site.
        foreach (self::PATTERN_REDIRECTS as $pattern => $target) {
            if (preg_match($pattern, $lower)) {
                return ['status' => 301, 'target' => $target, 'redirect' => null];
            }
        }

        foreach (self::GONE_PATTERNS as $pattern) {
            if (preg_match($pattern, $lower)) {
                return ['status' => 410, 'target' => null, 'redirect' => null];
            }
        }

        return null;
    }

    /**
     * Validates a redirect target. Returns a same-site path ("/x?y") or an absolute URL on an allowed host; null otherwise.
     */
    public function safeTarget(string $target): ?string
    {
        $target = trim($target);

        if ($target === '' || preg_match('/[\x00-\x1F\x7F\\\\]/', $target)) {
            return null;
        }

        if (str_starts_with($target, '/')) {
            // "//host" and "/\host" are protocol-relative URLs, not paths.
            return str_starts_with($target, '//') ? null : $target;
        }

        if (! preg_match('#^https?://#i', $target)) {
            return null;
        }

        $parts = parse_url($target);
        $host = Str::lower((string) ($parts['host'] ?? ''));

        if ($host === '' || isset($parts['user']) || isset($parts['pass']) || ! in_array($host, $this->allowedHosts(), true)) {
            return null;
        }

        return $target;
    }

    /**
     * Hosts an absolute redirect target may point to: the APP_URL host, its www/non-www twin and the company website host.
     *
     * @return array<int, string>
     */
    public function allowedHosts(): array
    {
        $hosts = [SeoUrls::host(), Str::lower((string) parse_url((string) settings('company.website'), PHP_URL_HOST))];
        $all = [];

        foreach (array_filter($hosts) as $host) {
            $bare = preg_replace('/^www\./', '', $host);
            $all[] = $bare;
            $all[] = 'www.'.$bare;
        }

        return array_values(array_unique($all));
    }

    /**
     * True when the path has an active stored redirect whose target is unsafe or points back to the path itself,
     * and $location is where a later handler wants to send the visitor because of that row.
     */
    public function isRefusedStoredRedirect(Request $request, string $location): bool
    {
        $path = Redirect::normalizePath('/'.ltrim($request->path(), '/'));

        try {
            $row = Redirect::findForPath($path);
        } catch (\Throwable) {
            return false;
        }

        if ($row === null || blank($row->to_url)) {
            return false;
        }

        $refused = $this->safeTarget((string) $row->to_url) === null || $this->pointsToSelf((string) $row->to_url, $path);

        return $refused && rtrim($location, '/') === rtrim(url()->to((string) $row->to_url), '/') || ($refused && $location === (string) $row->to_url);
    }

    protected function pointsToSelf(string $target, string $path): bool
    {
        $targetPath = Redirect::normalizePath((string) (parse_url($target, PHP_URL_PATH) ?: '/'));
        $targetHost = Str::lower((string) parse_url($target, PHP_URL_HOST));

        return Str::lower($targetPath) === Str::lower($path) && ($targetHost === '' || in_array($targetHost, $this->allowedHosts(), true));
    }

    /**
     * Carry campaign parameters over the redirect (so attribution survives); legacy WordPress parameters are dropped.
     */
    protected function withQuery(string $target, Request $request): string
    {
        $keep = array_intersect_key($request->query(), array_flip(SeoUrls::TRACKING_PARAMS));
        $keep = array_filter($keep, 'is_scalar');

        if ($keep === [] || str_contains($target, '?')) {
            return $target;
        }

        return $target.'?'.http_build_query($keep);
    }

    protected function wordPressQueryTarget(Request $request): ?string
    {
        foreach (['p', 'page_id'] as $key) {
            $id = $request->query($key);

            if (is_scalar($id) && ctype_digit((string) $id)) {
                return self::WP_POST_IDS[(int) $id] ?? '/';
            }
        }

        if ($request->query->has('attachment_id')) {
            return '/galerie-foto';
        }

        if ($request->query->has('wpr_templates') || $request->query->has('elementor_library')) {
            return '/';
        }

        return null;
    }

    /**
     * Cheap pre-check against a cached list of active source paths, so ordinary page views cost no query.
     */
    protected function hasRedirectFor(string $path): bool
    {
        try {
            $paths = Cache::rememberForever(self::CACHE_KEY, fn (): array => array_fill_keys(
                Redirect::query()->active()->pluck('from_path')->all(), true,
            ));

            return isset($paths[$path]);
        } catch (Throwable) {
            return false;
        }
    }
}
