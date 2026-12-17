<?php

namespace App\Services\Seo\Sitemap;

use App\Models\GalleryAlbum;
use App\Models\Media;
use App\Models\Page;
use App\Models\PortfolioItem;
use App\Models\Post;
use App\Models\Service;
use App\Services\Seo\SeoService;
use App\Services\Seo\SeoUrls;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Throwable;

/**
 * Dynamic XML sitemap: an index plus one file per section. Only published AND indexable records are listed.
 * The generated XML is cached; the cache version is bumped whenever a content model is saved or deleted
 * (see SeoServiceProvider), so the sitemap is never stale for longer than one request.
 */
class SitemapBuilder
{
    public const SECTIONS = ['pages', 'services', 'posts', 'portfolio'];

    public const CACHE_VERSION_KEY = 'seo.sitemap.version';

    public const CACHE_TTL_SECONDS = 21600;

    /** Listing / system pages without a CMS record (included only when a real, non catch-all route serves them). */
    public const STATIC_PATHS = ['/servicii', '/blog', '/portofoliu', '/galerie-foto', '/inainte-si-dupa', '/intrebari-frecvente', '/contact', '/cerere-oferta', '/programari'];

    public static function flush(): void
    {
        try {
            Cache::forever(self::CACHE_VERSION_KEY, (string) Str::uuid());
        } catch (Throwable) {
            // cache store unavailable (installer) – nothing to bust
        }
    }

    public function index(): string
    {
        return $this->remember('index', function (): string {
            $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

            foreach (self::SECTIONS as $section) {
                $entries = $this->entries($section);

                if ($entries === []) {
                    continue;
                }

                $lastmod = collect($entries)->pluck('lastmod')->filter()->max();
                $xml .= '  <sitemap><loc>'.$this->e(SeoUrls::absolute('/sitemap-'.$section.'.xml')).'</loc>'
                    .($lastmod ? '<lastmod>'.$lastmod.'</lastmod>' : '').'</sitemap>'."\n";
            }

            return $xml.'</sitemapindex>'."\n";
        });
    }

    public function section(string $section): ?string
    {
        if (! in_array($section, self::SECTIONS, true)) {
            return null;
        }

        return $this->remember('section.'.$section, function () use ($section): string {
            $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
                .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">'."\n";

            foreach ($this->entries($section) as $entry) {
                $xml .= '  <url><loc>'.$this->e($entry['loc']).'</loc>';

                if (! empty($entry['lastmod'])) {
                    $xml .= '<lastmod>'.$entry['lastmod'].'</lastmod>';
                }

                foreach ($entry['images'] as $image) {
                    $xml .= '<image:image><image:loc>'.$this->e($image).'</image:loc></image:image>';
                }

                $xml .= '</url>'."\n";
            }

            return $xml.'</urlset>'."\n";
        });
    }

    /**
     * @return array<int, array{loc: string, lastmod: ?string, images: array<int, string>}>
     */
    public function entries(string $section): array
    {
        if (app(SeoService::class)->indexingDiscouraged()) {
            return [];
        }

        return match ($section) {
            'pages' => $this->pages(),
            'services' => $this->models(Service::query()->published()->ordered()->with(['heroMedia', 'ogImage'])->get(), ['heroMedia']),
            'posts' => $this->models(Post::query()->published()->orderByDesc('published_at')->with(['coverMedia'])->get(), ['coverMedia']),
            'portfolio' => $this->portfolio(),
            default => [],
        };
    }

    /**
     * @return array<int, array{loc: string, lastmod: ?string, images: array<int, string>}>
     */
    protected function pages(): array
    {
        $entries = [];
        $latest = $this->latestContentChange();

        $entries[] = ['loc' => SeoUrls::absolute('/'), 'lastmod' => $latest, 'images' => []];

        foreach (self::STATIC_PATHS as $path) {
            if (! $this->hasDedicatedRoute($path)) {
                continue;
            }

            $lastmod = match ($path) {
                '/servicii' => $this->date(Service::query()->published()->max('updated_at')),
                '/blog' => $this->date(Post::query()->published()->max('updated_at')),
                '/portofoliu' => $this->date(PortfolioItem::query()->published()->max('updated_at')),
                '/galerie-foto' => $this->date(GalleryAlbum::query()->published()->max('updated_at')),
                default => null,
            };

            // Empty listings are thin pages: keep them out until they have content.
            if (in_array($path, ['/blog', '/portofoliu', '/galerie-foto'], true) && $lastmod === null) {
                continue;
            }

            $entries[] = ['loc' => SeoUrls::absolute($path), 'lastmod' => $lastmod, 'images' => []];
        }

        $pages = Page::query()->published()->orderBy('slug')->with('ogImage')->get();

        return array_merge($entries, $this->models($pages->reject(fn (Page $page): bool => in_array($page->slug, SeoUrls::HOME_SLUGS, true)), []));
    }

    /**
     * @return array<int, array{loc: string, lastmod: ?string, images: array<int, string>}>
     */
    protected function portfolio(): array
    {
        $entries = [];

        foreach (PortfolioItem::query()->published()->orderByDesc('completed_on')->orderByDesc('id')->with('coverMedia')->get() as $item) {
            if (! $this->indexable($item)) {
                continue;
            }

            $images = collect([$item->coverMedia])->merge($item->galleryMedia())->filter()->unique('id')
                ->map(fn (Media $media): ?string => $media->isImage() && filled($media->url) ? SeoUrls::absolute($media->url) : null)
                ->filter()->take(50)->values()->all();

            $entries[] = ['loc' => (string) SeoUrls::for($item), 'lastmod' => $this->date($item->updated_at), 'images' => $images];
        }

        return $entries;
    }

    /**
     * @param  iterable<int, Model>  $models
     * @param  array<int, string>  $imageRelations
     * @return array<int, array{loc: string, lastmod: ?string, images: array<int, string>}>
     */
    protected function models(iterable $models, array $imageRelations): array
    {
        $entries = [];

        foreach ($models as $model) {
            $loc = SeoUrls::for($model);

            if ($loc === null || ! $this->indexable($model)) {
                continue;
            }

            $images = [];

            foreach ($imageRelations as $relation) {
                $media = $model->{$relation};

                if ($media instanceof Media && $media->isImage() && filled($media->url)) {
                    $images[] = SeoUrls::absolute($media->url);
                }
            }

            $entries[] = ['loc' => $loc, 'lastmod' => $this->date($model->updated_at), 'images' => $images];
        }

        return $entries;
    }

    /**
     * Indexable = no "noindex" directive and no canonical pointing to a different URL.
     */
    protected function indexable(Model $model): bool
    {
        if (str_contains(Str::lower((string) $model->getAttribute('robots')), 'noindex')) {
            return false;
        }

        $canonical = (string) $model->getAttribute('canonical_url');

        return $canonical === '' || rtrim(SeoUrls::absolute($canonical), '/') === rtrim((string) SeoUrls::for($model), '/');
    }

    /**
     * True when a literal GET route (not a "/{slug}" style catch-all, not a fallback) serves the path.
     */
    public function hasDedicatedRoute(string $path): bool
    {
        $uri = trim($path, '/');

        foreach (Route::getRoutes()->getRoutesByMethod()['GET'] ?? [] as $route) {
            /** @var RoutingRoute $route */
            if ($route->uri() === $uri && ! $route->isFallback) {
                return true;
            }
        }

        return false;
    }

    protected function latestContentChange(): ?string
    {
        return $this->date(collect([
            Page::query()->published()->max('updated_at'),
            Service::query()->published()->max('updated_at'),
            Post::query()->published()->max('updated_at'),
        ])->filter()->max());
    }

    protected function date(mixed $value): ?string
    {
        return blank($value) ? null : Carbon::parse($value)->toAtomString();
    }

    protected function e(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    protected function remember(string $key, callable $callback): string
    {
        try {
            $version = Cache::get(self::CACHE_VERSION_KEY);

            if (! is_string($version)) {
                $version = (string) Str::uuid();
                Cache::forever(self::CACHE_VERSION_KEY, $version);
            }

            $discouraged = app(SeoService::class)->indexingDiscouraged() ? 'off' : 'on';

            return (string) Cache::remember("seo.sitemap.{$version}.{$discouraged}.".md5(SeoUrls::base()).".{$key}", self::CACHE_TTL_SECONDS, $callback);
        } catch (Throwable) {
            return (string) $callback();
        }
    }
}
