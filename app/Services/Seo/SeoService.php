<?php

namespace App\Services\Seo;

use App\Models\Media;
use App\Models\Page;
use App\Models\PortfolioItem;
use App\Models\Post;
use App\Models\Service;
use App\Services\Seo\Schema\JsonLd;
use App\Services\Seo\Schema\JsonLdBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Throwable;

/**
 * Builds the <head> SEO data of a public page.
 *
 * Inputs (all optional): the content model (anything using HasSeo), and an options array:
 *   title, description  – fallbacks coming from the controller / layout
 *   breadcrumbs         – [[label, url], …]
 *   type                – home | contact | service | article | portfolio | gallery | faq | page (auto-detected when omitted)
 *   faqs                – the exact Q&As the page renders (FAQPage is emitted only for these); false suppresses the
 *                         default (a Service model's own `faqs`)
 *   images              – Media records rendered on a gallery page (ImageObject)
 *   noindex             – force "noindex,follow" (previews, token pages, thin system pages)
 *   og_image            – Media to use for og:image
 *   has_next_page       – bool, for rel="next" on paginated listings
 */
class SeoService
{
    public const TITLE_MAX = 60;

    public const DESCRIPTION_MAX = 160;

    /** Path prefixes that must never be indexed, whatever the page says. */
    public const PRIVATE_PREFIXES = ['admin', 'install', 'portal', 'oferta', 'api', 'pg', 'livewire', 'dezabonare', 'gdpr/confirmare'];

    /** Supported locales (hreflang => app locale). Add a locale here + a URL strategy in alternates() to go multilingual. */
    public const LOCALES = ['ro' => 'ro'];

    public function __construct(protected JsonLdBuilder $schema) {}

    /**
     * @param  array<string, mixed>  $options
     */
    public function make(Request $request, ?Model $model = null, array $options = []): SeoData
    {
        $type = $this->detectType($request, $model, $options);
        $page = SeoUrls::pageNumber($request);
        $canonical = $this->canonical($request, $model);
        $title = $this->title($request, $model, $options, $type, $page);
        $description = $this->description($request, $model, $options, $type);
        $image = $this->image($model, $options);

        return new SeoData(
            title: $title,
            description: $description,
            canonical: $canonical,
            robots: $this->robots($request, $model, $options),
            ogType: $type === 'article' ? 'article' : 'website',
            siteName: $this->schema->brandName(),
            locale: 'ro_RO',
            image: $image,
            alternates: $this->alternates($canonical),
            verification: $this->verification(),
            jsonLd: $this->jsonLd($type, $model, $options, $canonical),
            prevUrl: $page > 1 ? ($page === 2 ? strtok($canonical, '?') : strtok($canonical, '?').'?page='.($page - 1)) : null,
            nextUrl: ! empty($options['has_next_page']) ? strtok($canonical, '?').'?page='.($page + 1) : null,
            publishedTime: $model instanceof Post ? $model->published_at?->toAtomString() : null,
            modifiedTime: $model instanceof Post ? $model->updated_at?->toAtomString() : null,
        );
    }

    /**
     * Global staging switch: `seo.discourage_indexing`.
     */
    public function indexingDiscouraged(): bool
    {
        return (bool) settings('seo.discourage_indexing', false);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public function detectType(Request $request, ?Model $model, array $options): string
    {
        if (is_string($options['type'] ?? null) && $options['type'] !== '') {
            return $options['type'];
        }

        $path = SeoUrls::normalizePath($request->path());

        return match (true) {
            $path === '/' => 'home',
            $path === '/contact' => 'contact',
            $path === '/intrebari-frecvente' => 'faq',
            $model instanceof Service => 'service',
            $model instanceof Post => 'article',
            $model instanceof PortfolioItem => 'portfolio',
            default => 'page',
        };
    }

    public function canonical(Request $request, ?Model $model): string
    {
        $custom = $model !== null && method_exists($model, 'seoCanonical') ? $model->seoCanonical() : null;

        if (filled($custom)) {
            return SeoUrls::absolute((string) $custom);
        }

        return SeoUrls::canonicalForRequest($request);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public function title(Request $request, ?Model $model, array $options, string $type, int $page = 1): string
    {
        $brand = $this->schema->brandName();
        $static = $this->staticMeta($request);

        $title = $model?->getAttribute('meta_title')
            ?: ($type === 'home' ? settings('seo.default_meta_title') : null)
            ?: ($static['title'] ?? null)
            ?: ($model !== null && method_exists($model, 'seoTitle') ? $model->seoTitle() : null)
            ?: ($options['title'] ?? null)
            ?: $brand;

        $title = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $title)));

        if ($page > 1) {
            $title .= ' – '.__('seo.page_n', ['page' => $page]);
        }

        $suffix = (string) settings('seo.title_suffix', ' | '.$brand);

        if ($suffix !== '' && ! Str::contains(Str::lower($title), Str::lower($brand)) && mb_strlen($title.$suffix) <= self::TITLE_MAX) {
            $title .= $suffix;
        }

        return $title;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public function description(Request $request, ?Model $model, array $options, string $type): ?string
    {
        $static = $this->staticMeta($request);

        $description = $model?->getAttribute('meta_description')
            ?: ($type === 'home' ? settings('seo.default_meta_description') : null)
            ?: ($static['description'] ?? null)
            ?: ($model !== null && method_exists($model, 'seoDescription') ? $model->seoDescription() : null)
            ?: ($options['description'] ?? null)
            ?: settings('seo.default_meta_description');

        return JsonLd::text((string) $description, self::DESCRIPTION_MAX);
    }

    /**
     * Robots directive. Order: global staging switch → private paths / previews / variants / explicit noindex →
     * model value → site default.
     *
     * @param  array<string, mixed>  $options
     */
    public function robots(Request $request, ?Model $model, array $options): string
    {
        if ($this->indexingDiscouraged()) {
            return 'noindex,nofollow';
        }

        $path = trim(SeoUrls::normalizePath($request->path()), '/');

        foreach (self::PRIVATE_PREFIXES as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return 'noindex,nofollow';
            }
        }

        if (! empty($options['noindex']) || $request->query->has('preview') || SeoUrls::variantParams($request) !== [] || $this->isUnpublished($model)) {
            return 'noindex,follow';
        }

        $robots = ($model !== null && method_exists($model, 'seoRobots') ? $model->seoRobots() : null)
            ?: settings('seo.default_robots', 'index,follow');

        $robots = Str::lower(str_replace(' ', '', (string) $robots));

        return str_contains($robots, 'noindex') ? $robots : $robots.',max-image-preview:large';
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{url: string, width: ?int, height: ?int, alt: ?string, type: ?string}|null
     */
    public function image(?Model $model, array $options): ?array
    {
        $candidates = [$options['og_image'] ?? null];

        if ($model !== null) {
            foreach (['ogImage', 'heroMedia', 'coverMedia'] as $relation) {
                if (method_exists($model, $relation)) {
                    $candidates[] = rescue(fn () => $model->{$relation}, null, false);
                }
            }
        }

        $defaultId = settings('seo.default_og_image_media_id');

        if ($defaultId) {
            $candidates[] = rescue(fn () => Media::query()->find($defaultId), null, false);
        }

        foreach ($candidates as $media) {
            if ($media instanceof Media && $media->isImage() && $media->mime !== 'image/svg+xml' && filled($media->url)) {
                // Social crawlers handle JPEG/PNG best: prefer the stored original over WebP variants.
                return [
                    'url' => SeoUrls::absolute($media->url),
                    'width' => $media->width,
                    'height' => $media->height,
                    'alt' => $media->alt,
                    'type' => $media->mime,
                ];
            }
        }

        // No image on the page and no default chosen in SEO → Setări: the bundled 1200×630 brand card.
        if (is_file(public_path('img/brand/og-default.jpg'))) {
            return ['url' => SeoUrls::absolute('/img/brand/og-default.jpg'), 'width' => 1200, 'height' => 630, 'alt' => $this->schema->brandName(), 'type' => 'image/jpeg'];
        }

        if (is_file(public_path('img/brand/mark-512.png'))) {
            return ['url' => SeoUrls::absolute('/img/brand/mark-512.png'), 'width' => 512, 'height' => 512, 'alt' => $this->schema->brandName(), 'type' => 'image/png'];
        }

        return null;
    }

    /**
     * hreflang alternates. One locale today: the page itself for "ro" and "x-default".
     *
     * @return array<string, string>
     */
    public function alternates(string $canonical): array
    {
        $alternates = [];

        foreach (array_keys(self::LOCALES) as $hreflang) {
            $alternates[$hreflang] = $canonical;
        }

        $alternates['x-default'] = $canonical;

        return $alternates;
    }

    /**
     * @return array<string, string>
     */
    public function verification(): array
    {
        return array_filter([
            'google-site-verification' => $this->token(settings('seo.google_site_verification')),
            'msvalidate.01' => $this->token(settings('seo.bing_site_verification')),
            'facebook-domain-verification' => $this->token(settings('seo.facebook_domain_verification')),
        ]);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>|null
     */
    public function jsonLd(string $type, ?Model $model, array $options, string $canonical): ?array
    {
        $nodes = [];

        try {
            if (in_array($type, ['home', 'contact'], true)) {
                $nodes[] = $this->schema->organization();
                $nodes[] = $this->schema->autoRepair();
                $nodes[] = $this->schema->webSite();
            }

            if ($model instanceof Service) {
                $nodes[] = $this->schema->service($model, $canonical);
            } elseif ($model instanceof Post) {
                $nodes[] = $this->schema->article($model, $canonical);
            } elseif ($model instanceof PortfolioItem) {
                array_push($nodes, ...$this->schema->portfolioImages($model));
            }

            foreach ((array) ($options['images'] ?? []) as $media) {
                if ($media instanceof Media) {
                    $nodes[] = $this->schema->imageObject($media);
                }
            }

            $faqs = $options['faqs'] ?? $this->visibleFaqs($type, $model);

            if ($faqs !== false && ! empty($faqs)) {
                $nodes[] = $this->schema->faqPage(is_iterable($faqs) ? $faqs : []);
            }

            if (! empty($options['breadcrumbs']) && is_iterable($options['breadcrumbs'])) {
                // The layout passes the trail without the home item (it prints "Acasă" itself): mirror that here.
                $crumbs = array_values(array_map(fn ($crumb): array => (array) $crumb, collect($options['breadcrumbs'])->all()));
                $firstUrl = $crumbs[0]['url'] ?? $crumbs[0]['href'] ?? null;

                if ($type !== 'home' && ! in_array($firstUrl, ['/', SeoUrls::absolute('/')], true)) {
                    array_unshift($crumbs, ['label' => __('seo.home'), 'url' => '/']);
                }

                $last = count($crumbs) - 1;

                if (blank($crumbs[$last]['url'] ?? $crumbs[$last]['href'] ?? null)) {
                    $crumbs[$last]['url'] = $canonical;
                }

                $nodes[] = $this->schema->breadcrumbs($crumbs);
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        return JsonLd::graph(array_values(array_filter($nodes)));
    }

    /**
     * SEO copy for system pages without a CMS record (listings, contact, forms): lang/ro/seo.php → "static".
     *
     * @return array{title?: string, description?: string}
     */
    public function staticMeta(Request $request): array
    {
        $path = SeoUrls::normalizePath($request->path());
        $meta = Lang::get('seo.static');

        return is_array($meta) && is_array($meta[$path] ?? null) ? $meta[$path] : [];
    }

    /**
     * The Q&As the site templates render for this page (mirrors Site\ServiceController::show and Site\FaqController):
     * a service page shows its own `faqs` JSON plus the published Faq rows of the service; the FAQ page shows every
     * published Faq. Other pages get FAQPage markup only when the view passes `faqs` explicitly.
     *
     * @return array<int, array{question: string, answer: string}>
     */
    public function visibleFaqs(string $type, ?Model $model): array
    {
        $rows = collect();

        if ($model instanceof Service) {
            foreach ((array) $model->faqs as $faq) {
                $faq = (array) $faq;
                $rows->push(['question' => (string) ($faq['question'] ?? $faq['title'] ?? ''), 'answer' => (string) ($faq['answer'] ?? $faq['text'] ?? '')]);
            }

            $rows = $rows->concat($model->serviceFaqs()->published()->ordered()->get()
                ->map(fn ($faq): array => ['question' => (string) $faq->question, 'answer' => (string) $faq->answer]));
        } elseif ($type === 'faq') {
            $rows = \App\Models\Faq::query()->published()->ordered()->get()
                ->map(fn ($faq): array => ['question' => (string) $faq->question, 'answer' => (string) $faq->answer]);
        }

        return $rows->filter(fn (array $faq): bool => filled($faq['question']) && filled($faq['answer']))->unique('question')->values()->all();
    }

    protected function isUnpublished(?Model $model): bool
    {
        return match (true) {
            $model instanceof Post => ! $model->isPublished(),
            $model instanceof Page, $model instanceof Service, $model instanceof PortfolioItem => ! $model->is_published,
            default => false,
        };
    }

    protected function token(mixed $value): ?string
    {
        $value = trim((string) $value);

        // Accept a pasted full <meta … content="TOKEN"> tag as well as the bare token.
        if (preg_match('/content=["\']([^"\']+)["\']/i', $value, $m)) {
            $value = $m[1];
        }

        return preg_match('/^[A-Za-z0-9_\-=.]{6,128}$/', $value) ? $value : null;
    }
}
