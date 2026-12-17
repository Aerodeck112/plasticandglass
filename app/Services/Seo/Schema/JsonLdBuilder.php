<?php

namespace App\Services\Seo\Schema;

use App\Models\Media;
use App\Models\PortfolioItem;
use App\Models\Post;
use App\Models\Service;
use App\Models\Testimonial;
use App\Services\Seo\SeoUrls;
use Illuminate\Support\Str;
use Throwable;

/**
 * Typed builder for the structured data of the public site.
 *
 * Company facts come only from `settings('company.*')`: a property is emitted only when the matching setting has a
 * value. Nothing is inferred (no opening hours, no rating, no price range, no geo) and `aggregateRating` requires both
 * an explicit admin opt-in and real, verified, published testimonials.
 */
class JsonLdBuilder
{
    public function businessId(): string
    {
        return SeoUrls::base().'/#business';
    }

    public function organizationId(): string
    {
        return SeoUrls::base().'/#organization';
    }

    public function websiteId(): string
    {
        return SeoUrls::base().'/#website';
    }

    public function brandName(): string
    {
        return (string) settings('company.name', config('app.name'));
    }

    /**
     * LocalBusiness (AutoRepair) – home and contact pages, where the NAP is visible.
     */
    public function autoRepair(): JsonLdNode
    {
        $node = JsonLdNode::make('AutoRepair', $this->businessId())
            ->set('name', $this->brandName())
            ->set('legalName', settings('company.legal_name'))
            ->set('url', SeoUrls::base().'/')
            ->set('telephone', $this->phone())
            ->set('email', settings('company.email'))
            ->set('vatID', $this->vatId())
            ->set('foundingDate', $this->foundingDate())
            ->set('image', $this->logoUrl())
            ->set('logo', $this->logoUrl())
            ->set('address', $this->postalAddress())
            ->set('geo', $this->geo())
            ->set('hasMap', settings('company.maps_url'))
            ->set('openingHoursSpecification', OpeningHours::specifications(settings('company.schedule')))
            ->set('sameAs', $this->sameAs())
            ->set('areaServed', $this->areaServed())
            ->set('contactPoint', $this->contactPoint())
            ->set('aggregateRating', $this->aggregateRating());

        if (! $node->isEmpty()) {
            $node->set('parentOrganization', JsonLdNode::ref($this->organizationId()));
        }

        return $node;
    }

    public function organization(): JsonLdNode
    {
        return JsonLdNode::make('Organization', $this->organizationId())
            ->set('name', $this->brandName())
            ->set('legalName', settings('company.legal_name'))
            ->set('url', SeoUrls::base().'/')
            ->set('logo', $this->logoUrl())
            ->set('email', settings('company.email'))
            ->set('telephone', $this->phone())
            ->set('vatID', $this->vatId())
            ->set('foundingDate', $this->foundingDate())
            ->set('address', $this->postalAddress())
            ->set('sameAs', $this->sameAs())
            ->set('contactPoint', $this->contactPoint());
    }

    public function webSite(): JsonLdNode
    {
        return JsonLdNode::make('WebSite', $this->websiteId())
            ->set('name', $this->brandName())
            ->set('url', SeoUrls::base().'/')
            ->set('inLanguage', 'ro-RO')
            ->set('description', settings('site.tagline'))
            ->set('publisher', JsonLdNode::ref($this->organizationId()));
    }

    /**
     * Compact provider node for pages that do not carry the full business markup.
     */
    public function businessSummary(): JsonLdNode
    {
        return JsonLdNode::make('AutoRepair', $this->businessId())
            ->set('name', $this->brandName())
            ->set('url', SeoUrls::base().'/')
            ->set('telephone', $this->phone())
            ->set('address', $this->postalAddress());
    }

    public function contactPoint(): ?JsonLdNode
    {
        $phone = $this->phone();

        if ($phone === null) {
            return null;
        }

        return JsonLdNode::make('ContactPoint')
            ->set('telephone', $phone)
            ->set('email', settings('company.email'))
            ->set('contactType', 'customer service')
            ->set('areaServed', 'RO')
            ->set('availableLanguage', ['Romanian']);
    }

    public function postalAddress(): ?JsonLdNode
    {
        $street = settings('company.address');
        $city = settings('company.city');

        if (blank($street) && blank($city)) {
            return null;
        }

        return JsonLdNode::make('PostalAddress')
            ->set('streetAddress', $street)
            ->set('addressLocality', $city)
            ->set('addressRegion', settings('company.county'))
            ->set('postalCode', settings('company.postal_code'))
            ->set('addressCountry', 'RO');
    }

    public function geo(): ?JsonLdNode
    {
        $lat = settings('company.geo_lat');
        $lng = settings('company.geo_lng');

        if (! is_numeric($lat) || ! is_numeric($lng)) {
            return null;
        }

        return JsonLdNode::make('GeoCoordinates')->set('latitude', (float) $lat)->set('longitude', (float) $lng);
    }

    /**
     * @return array<int, string>
     */
    public function sameAs(): array
    {
        $urls = [];

        foreach (['facebook_url', 'instagram_url', 'youtube_url', 'tiktok_url'] as $key) {
            $url = trim((string) settings('company.'.$key));

            if (preg_match('#^https://#i', $url)) {
                $urls[] = $url;
            }
        }

        return array_values(array_unique($urls));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function areaServed(): array
    {
        $areas = settings('seo.area_served') ?: settings('company.city');
        $areas = is_array($areas) ? $areas : preg_split('/\s*[,;]\s*/u', (string) $areas);

        return array_values(array_map(
            fn (string $name): array => ['@type' => 'City', 'name' => $name],
            array_filter(array_map(fn ($area): string => trim((string) $area), (array) $areas)),
        ));
    }

    /**
     * Only with the admin switch `seo.aggregate_rating_enabled` AND real verified, published, rated testimonials.
     */
    public function aggregateRating(): ?JsonLdNode
    {
        if (! settings('seo.aggregate_rating_enabled', false)) {
            return null;
        }

        try {
            $query = Testimonial::query()->published()->where('is_verified', true)->whereNotNull('rating')->whereBetween('rating', [1, 5]);
            $count = (clone $query)->count();

            if ($count === 0) {
                return null;
            }

            return JsonLdNode::make('AggregateRating')
                ->set('ratingValue', round((float) (clone $query)->avg('rating'), 1))
                ->set('reviewCount', $count)
                ->set('bestRating', 5)
                ->set('worstRating', 1);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Service page. The provider points at the business node.
     */
    public function service(Service $service, ?string $url = null): JsonLdNode
    {
        $url ??= SeoUrls::for($service);

        return JsonLdNode::make('Service', $url ? $url.'#service' : null)
            ->set('name', $service->title)
            ->set('serviceType', $service->short_title ?: $service->title)
            ->set('description', JsonLd::text($service->excerpt ?: $service->meta_description, 300))
            ->set('url', $url)
            ->set('image', $this->image($service->heroMedia))
            ->set('areaServed', $this->areaServed())
            ->set('provider', $this->businessSummary());
    }

    /**
     * @param  array<int, mixed>  $breadcrumbs  [[label, url], …] or [['label' => …, 'url' => …], …]
     */
    public function breadcrumbs(array $breadcrumbs): ?JsonLdNode
    {
        $items = [];
        $position = 0;

        foreach ($breadcrumbs as $crumb) {
            $crumb = (array) $crumb;
            $label = JsonLd::text((string) ($crumb['label'] ?? $crumb['title'] ?? $crumb['name'] ?? $crumb[0] ?? ''));
            $url = $crumb['url'] ?? $crumb['href'] ?? $crumb[1] ?? null;

            if ($label === null) {
                continue;
            }

            $items[] = JsonLdNode::make('ListItem')
                ->set('position', ++$position)
                ->set('name', $label)
                ->set('item', filled($url) ? SeoUrls::absolute((string) $url) : null);
        }

        return count($items) < 2 ? null : JsonLdNode::make('BreadcrumbList')->set('itemListElement', $items);
    }

    public function article(Post $post, ?string $url = null): JsonLdNode
    {
        $url ??= SeoUrls::for($post);
        $author = $post->author?->name;

        return JsonLdNode::make('BlogPosting', $url ? $url.'#article' : null)
            ->set('headline', Str::limit((string) $post->title, 110, ''))
            ->set('description', JsonLd::text($post->excerpt ?: $post->meta_description, 300))
            ->set('url', $url)
            ->set('mainEntityOfPage', $url)
            ->set('inLanguage', 'ro-RO')
            ->set('datePublished', $post->published_at?->toAtomString() ?? $post->created_at?->toAtomString())
            ->set('dateModified', $post->updated_at?->toAtomString())
            ->set('image', $this->image($post->coverMedia))
            ->set('articleSection', $post->category?->name)
            ->set('author', filled($author)
                ? JsonLdNode::make('Person')->set('name', $author)
                : JsonLdNode::make('Organization', $this->organizationId())->set('name', $this->brandName()))
            ->set('publisher', JsonLdNode::make('Organization', $this->organizationId())->set('name', $this->brandName())->set('logo', $this->logoUrl()));
    }

    /**
     * FAQPage – call ONLY with the exact questions and answers the page renders.
     *
     * @param  iterable<int, mixed>  $faqs  rows with question/answer (arrays, Faq models or [q, a] pairs)
     */
    public function faqPage(iterable $faqs): ?JsonLdNode
    {
        $entities = [];

        foreach ($faqs as $faq) {
            $faq = is_object($faq) && method_exists($faq, 'toArray') ? $faq->toArray() : (array) $faq;
            $question = JsonLd::text((string) ($faq['question'] ?? $faq['q'] ?? $faq[0] ?? ''));
            $answer = JsonLd::text((string) ($faq['answer'] ?? $faq['a'] ?? $faq[1] ?? ''));

            if ($question === null || $answer === null) {
                continue;
            }

            $entities[] = JsonLdNode::make('Question')
                ->set('name', $question)
                ->set('acceptedAnswer', JsonLdNode::make('Answer')->set('text', $answer));
        }

        return $entities === [] ? null : JsonLdNode::make('FAQPage')->set('mainEntity', $entities);
    }

    public function imageObject(?Media $media, ?string $caption = null): ?JsonLdNode
    {
        if ($media === null || ! $media->isImage() || blank($media->url)) {
            return null;
        }

        return JsonLdNode::make('ImageObject')
            ->set('contentUrl', SeoUrls::absolute($media->url))
            ->set('url', SeoUrls::absolute($media->url))
            ->set('width', $media->width)
            ->set('height', $media->height)
            ->set('caption', $caption ?: $media->alt)
            ->set('name', $media->title ?: $media->alt);
    }

    /**
     * Images of a portfolio case (cover + gallery).
     *
     * @return array<int, JsonLdNode>
     */
    public function portfolioImages(PortfolioItem $item): array
    {
        $media = collect([$item->coverMedia])->merge($item->galleryMedia())->filter()->unique('id');

        return $media->map(fn (Media $m): ?JsonLdNode => $this->imageObject($m))->filter()->values()->all();
    }

    protected function image(?Media $media): ?string
    {
        return $media !== null && $media->isImage() && filled($media->url) ? SeoUrls::absolute($media->url) : null;
    }

    protected function phone(): ?string
    {
        $phone = preg_replace('/[^\d+]/', '', (string) settings('company.phone'));

        return $phone === '' || $phone === null ? null : $phone;
    }

    protected function vatId(): ?string
    {
        $cui = trim((string) settings('company.cui'));

        return $cui === '' ? null : $cui;
    }

    protected function foundingDate(): ?string
    {
        $date = trim((string) settings('company.founded_on'));

        return preg_match('/^\d{4}(-\d{2}-\d{2})?$/', $date) ? $date : null;
    }

    public function logoUrl(): ?string
    {
        try {
            $id = settings('site.logo_media_id');
            $media = $id ? Media::query()->find($id) : null;

            if ($media !== null && filled($media->url)) {
                return SeoUrls::absolute($media->url);
            }
        } catch (Throwable) {
            // media table not available – fall through
        }

        return is_file(public_path('img/brand/mark-512.png')) ? SeoUrls::absolute('/img/brand/mark-512.png') : null;
    }
}
