<?php

namespace App\Models;

use App\Enums\ServiceAnimation;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\HasSeo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Service offered by the workshop (public service page + reference for leads/quotes).
 *
 * Table: `services`
 */
class Service extends Model
{
    use Auditable, HasFactory, HasSeo;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'show_on_home' => false,
        'sort_order' => 0,
        'is_published' => false,
    ];

    protected $fillable = [
        'slug',
        'title',
        'short_title',
        'category',
        'excerpt',
        'body',
        'process_steps',
        'faqs',
        'benefits',
        'icon',
        'hero_media_id',
        'animation',
        'show_on_home',
        'sort_order',
        'is_published',
        'meta_title',
        'meta_description',
        'canonical_url',
        'robots',
        'og_image_media_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'process_steps' => 'array',
            'faqs' => 'array',
            'benefits' => 'array',
            'animation' => ServiceAnimation::class,
            'show_on_home' => 'boolean',
            'sort_order' => 'integer',
            'is_published' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Media, $this>
     */
    public function heroMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    /**
     * @return HasMany<Lead, $this>
     */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    /**
     * @return HasMany<Faq, $this>
     */
    public function serviceFaqs(): HasMany
    {
        return $this->hasMany(Faq::class);
    }

    /**
     * @return HasMany<PortfolioItem, $this>
     */
    public function portfolioItems(): HasMany
    {
        return $this->hasMany(PortfolioItem::class);
    }

    /**
     * @return HasMany<BeforeAfter, $this>
     */
    public function beforeAfters(): HasMany
    {
        return $this->hasMany(BeforeAfter::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function scopeOnHome(Builder $query): Builder
    {
        return $query->where('show_on_home', true);
    }
}
