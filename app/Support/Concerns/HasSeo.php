<?php

namespace App\Support\Concerns;

use App\Models\Media;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * For models whose table has the SEO column set (SeoColumns::add()):
 * meta_title, meta_description, canonical_url, robots, og_image_media_id.
 */
trait HasSeo
{
    /**
     * @return BelongsTo<Media, $this>
     */
    public function ogImage(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'og_image_media_id');
    }

    /**
     * Meta title with fallback to the model's title/name.
     */
    public function seoTitle(): ?string
    {
        return $this->meta_title ?: ($this->title ?? $this->name ?? null);
    }

    /**
     * Meta description with fallback to a plain-text excerpt/summary (max 160 chars).
     */
    public function seoDescription(): ?string
    {
        $text = $this->meta_description ?: ($this->excerpt ?? $this->summary ?? null);

        return filled($text) ? Str::limit(trim(strip_tags((string) $text)), 160) : null;
    }

    /**
     * Robots directive; null means "use the site default".
     */
    public function seoRobots(): ?string
    {
        return $this->robots ?: null;
    }

    public function seoCanonical(): ?string
    {
        return $this->canonical_url ?: null;
    }
}
