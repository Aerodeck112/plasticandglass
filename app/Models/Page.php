<?php

namespace App\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\HasSeo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * CMS page. Legal pages (`is_legal`) flagged `needs_legal_review` must be reviewed by the company before publishing.
 *
 * Table: `pages`
 */
class Page extends Model
{
    use Auditable, HasFactory, HasSeo;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'template' => 'default',
        'is_published' => false,
        'is_legal' => false,
        'needs_legal_review' => false,
    ];

    protected $fillable = [
        'slug',
        'title',
        'template',
        'excerpt',
        'body',
        'blocks',
        'is_published',
        'published_at',
        'is_legal',
        'needs_legal_review',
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
            'blocks' => 'array',
            'is_published' => 'boolean',
            'published_at' => 'datetime',
            'is_legal' => 'boolean',
            'needs_legal_review' => 'boolean',
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true)
            ->where(fn (Builder $q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    public function scopeLegal(Builder $query): Builder
    {
        return $query->where('is_legal', true);
    }
}
