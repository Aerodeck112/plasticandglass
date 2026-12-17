<?php

namespace App\Models;

use App\Enums\ProspectSourceType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Configured source of B2B prospects (manual entry, CSV import, API, directory, website).
 *
 * Table: `prospect_sources`
 */
class ProspectSource extends Model
{
    use HasFactory;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'type' => 'manual',
        'is_enabled' => false,
    ];

    protected $fillable = [
        'key',
        'name',
        'type',
        'config',
        'is_enabled',
        'last_run_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ProspectSourceType::class,
            'config' => 'array',
            'is_enabled' => 'boolean',
            'last_run_at' => 'datetime',
        ];
    }

    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('is_enabled', true);
    }
}
