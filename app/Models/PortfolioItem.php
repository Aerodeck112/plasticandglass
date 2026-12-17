<?php

namespace App\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\HasSeo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Portfolio case (completed job). `gallery` is an ordered array of media ids.
 *
 * Table: `portfolio_items`
 */
class PortfolioItem extends Model
{
    use Auditable, HasFactory, HasSeo;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_published' => false,
    ];

    protected $fillable = [
        'slug',
        'title',
        'summary',
        'body',
        'service_id',
        'vehicle_label',
        'cover_media_id',
        'gallery',
        'completed_on',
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
            'gallery' => 'array',
            'completed_on' => 'date',
            'is_published' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @return BelongsTo<Media, $this>
     */
    public function coverMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    /**
     * Media records of the gallery, in the stored order.
     *
     * @return Collection<int, Media>
     */
    public function galleryMedia(): Collection
    {
        $ids = array_values(array_filter((array) $this->gallery));

        if ($ids === []) {
            return (new Media)->newCollection();
        }

        return Media::query()->whereIn('id', $ids)->get()
            ->sortBy(fn (Media $media) => array_search($media->id, $ids))
            ->values();
    }
}
