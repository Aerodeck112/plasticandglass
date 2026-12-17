<?php

namespace App\Models;

use App\Enums\PostStatus;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\HasSeo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Blog article. AI generated drafts (`ai_generated`) must be reviewed (`reviewed_by`) before publishing.
 *
 * Table: `posts`
 */
class Post extends Model
{
    use Auditable, HasFactory, HasSeo;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
        'ai_generated' => false,
    ];

    protected $fillable = [
        'slug',
        'title',
        'excerpt',
        'body',
        'cover_media_id',
        'category_id',
        'author_id',
        'status',
        'published_at',
        'ai_generated',
        'reviewed_by',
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
            'status' => PostStatus::class,
            'published_at' => 'datetime',
            'ai_generated' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Media, $this>
     */
    public function coverMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    /**
     * @return BelongsTo<PostCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(PostCategory::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', PostStatus::Published->value)
            ->where(fn (Builder $q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    public function isPublished(): bool
    {
        return $this->status === PostStatus::Published && ($this->published_at === null || $this->published_at->isPast());
    }
}
