<?php

namespace App\Models;

use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Before/after comparison. `is_illustrative` = not a real job of the company; the UI must label it as illustrative.
 *
 * Table: `before_afters`
 */
class BeforeAfter extends Model
{
    use Auditable, HasFactory;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_illustrative' => false,
        'sort_order' => 0,
        'is_published' => false,
    ];

    protected $fillable = [
        'title',
        'description',
        'service_id',
        'before_media_id',
        'after_media_id',
        'is_illustrative',
        'sort_order',
        'is_published',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_illustrative' => 'boolean',
            'sort_order' => 'integer',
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
    public function beforeMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    /**
     * @return BelongsTo<Media, $this>
     */
    public function afterMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }
}
