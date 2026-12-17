<?php

namespace App\Services\Seo;

use App\Services\Seo\Schema\JsonLd;

/**
 * Everything the `site.partials.seo-head` partial prints for one page. Built by SeoService.
 */
final class SeoData
{
    /**
     * @param  array{url: string, width: ?int, height: ?int, alt: ?string, type: ?string}|null  $image
     * @param  array<string, string>  $alternates  hreflang => absolute URL
     * @param  array<string, string>  $verification  meta name => content
     * @param  array<string, mixed>|null  $jsonLd  complete JSON-LD document (@context + @graph) or null
     */
    public function __construct(
        public string $title,
        public ?string $description,
        public string $canonical,
        public string $robots,
        public string $ogType = 'website',
        public string $siteName = '',
        public string $locale = 'ro_RO',
        public ?array $image = null,
        public array $alternates = [],
        public array $verification = [],
        public ?array $jsonLd = null,
        public ?string $prevUrl = null,
        public ?string $nextUrl = null,
        public ?string $publishedTime = null,
        public ?string $modifiedTime = null,
    ) {}

    public function isIndexable(): bool
    {
        return ! str_contains($this->robots, 'noindex');
    }

    public function twitterCard(): string
    {
        return $this->image !== null && ($this->image['width'] ?? 0) >= 600 ? 'summary_large_image' : 'summary';
    }

    /**
     * Script-safe JSON for the ld+json block ('' when there is no structured data).
     */
    public function jsonLdString(): string
    {
        return $this->jsonLd === null ? '' : JsonLd::encode($this->jsonLd);
    }
}
