<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Sales pipeline stage (seeded, admin-editable). `is_won` / `is_lost` mark closing stages; one stage `is_default`.
 *
 * Table: `pipeline_stages`
 */
class PipelineStage extends Model
{
    use HasFactory;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'color' => 'gray',
        'sort_order' => 0,
        'is_won' => false,
        'is_lost' => false,
        'is_default' => false,
    ];

    protected $fillable = [
        'key',
        'name',
        'color',
        'sort_order',
        'is_won',
        'is_lost',
        'is_default',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_won' => 'boolean',
            'is_lost' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Lead, $this>
     */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public static function defaultStage(): ?self
    {
        return static::query()->where('is_default', true)->orderBy('sort_order')->first()
            ?? static::query()->orderBy('sort_order')->orderBy('id')->first();
    }

    public static function findByKey(string $key): ?self
    {
        return static::query()->where('key', $key)->first();
    }

    public function isClosing(): bool
    {
        return $this->is_won || $this->is_lost;
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('is_won', false)->where('is_lost', false);
    }
}
