<?php

namespace App\Services\Seo;

use App\Models\Page;
use App\Models\PortfolioItem;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Service;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Single source of truth for public URLs used by the SEO layer (canonicals, sitemap, JSON-LD, llms.txt, internal links).
 *
 * All absolute URLs are built from APP_URL (never from the request host), so a request that reaches the application
 * through an alias host (www, IP, old domain) still advertises the canonical host.
 */
class SeoUrls
{
    /** Path prefixes of the public sections (kept in one place; mirrors routes/site.php). */
    public const SERVICES = '/servicii';

    public const BLOG = '/blog';

    public const BLOG_CATEGORY = '/blog/categorie';

    public const PORTFOLIO = '/portofoliu';

    /** Page slugs that are rendered at "/" instead of "/{slug}". */
    public const HOME_SLUGS = ['acasa', 'home'];

    /** Query parameters that never belong in a canonical URL (tracking / click ids / legacy WordPress). */
    public const TRACKING_PARAMS = [
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id',
        'gclid', 'gbraid', 'wbraid', 'fbclid', 'msclkid', 'dclid', 'yclid', 'mc_cid', 'mc_eid', '_ga', '_gl', 'ref', 'srsltid',
    ];

    public static function base(): string
    {
        $base = rtrim((string) config('app.url'), '/');

        return $base !== '' ? $base : 'http://localhost';
    }

    public static function host(): string
    {
        return Str::lower((string) parse_url(self::base(), PHP_URL_HOST));
    }

    /**
     * Absolute URL for a site path ("/servicii/vopsitorie-auto"). Already absolute http(s) URLs are returned untouched.
     */
    public static function absolute(?string $path): string
    {
        $path = trim((string) $path);

        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }

        $path = '/'.ltrim($path, '/');

        return $path === '/' ? self::base().'/' : self::base().rtrim($path, '/');
    }

    /**
     * Public path of a content model, or null when the model has no public page.
     */
    public static function pathFor(Model $model): ?string
    {
        $slug = (string) ($model->getAttribute('slug') ?? '');

        if ($slug === '') {
            return null;
        }

        return match (true) {
            $model instanceof Service => self::SERVICES.'/'.$slug,
            $model instanceof Post => self::BLOG.'/'.$slug,
            $model instanceof PostCategory => self::BLOG_CATEGORY.'/'.$slug,
            $model instanceof PortfolioItem => self::PORTFOLIO.'/'.$slug,
            $model instanceof Page => in_array($slug, self::HOME_SLUGS, true) ? '/' : '/'.$slug,
            default => null,
        };
    }

    public static function for(Model $model): ?string
    {
        $path = self::pathFor($model);

        return $path === null ? null : self::absolute($path);
    }

    /**
     * Normalised request path: leading slash, lower-case, no trailing slash, no "index.php".
     */
    public static function normalizePath(string $path): string
    {
        $path = '/'.trim(Str::lower(rawurldecode($path)), '/');
        $path = preg_replace('#^/index\.php(/|$)#', '/', $path) ?? $path;
        $path = preg_replace('#/{2,}#', '/', $path) ?? $path;

        return $path === '/' ? '/' : rtrim($path, '/');
    }

    /**
     * Current page number of a paginated listing (>= 1).
     */
    public static function pageNumber(Request $request): int
    {
        $page = $request->query('page');

        return is_scalar($page) && ctype_digit((string) $page) ? max(1, (int) $page) : 1;
    }

    /**
     * Self-referential canonical for a request: APP_URL host, lower-case path, no trailing slash, no tracking or
     * filter parameters. Only `?page=N` (N > 1) survives, so each page of a paginated listing is canonical to itself.
     */
    public static function canonicalForRequest(Request $request): string
    {
        $url = self::absolute(self::normalizePath($request->path()));
        $page = self::pageNumber($request);

        return $page > 1 ? $url.'?page='.$page : $url;
    }

    /**
     * Query keys of the request that are neither tracking parameters nor the pagination parameter
     * (i.e. search / filter / sort variants that must not be indexed).
     *
     * @return array<int, string>
     */
    public static function variantParams(Request $request): array
    {
        return array_values(array_filter(
            array_map('strval', array_keys($request->query())),
            fn (string $key): bool => $key !== 'page' && ! in_array(Str::lower($key), self::TRACKING_PARAMS, true),
        ));
    }
}
