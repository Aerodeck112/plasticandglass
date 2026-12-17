<?php

namespace App\Models;

use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * 301/302 redirect from a legacy path. `from_path` is stored normalised (leading slash, no trailing slash, no query).
 *
 * Table: `redirects`
 */
class Redirect extends Model
{
    use Auditable, HasFactory;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status_code' => 301,
        'hits' => 0,
        'is_active' => true,
    ];

    protected $fillable = [
        'from_path',
        'to_url',
        'status_code',
        'hits',
        'last_hit_at',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status_code' => 'integer',
            'hits' => 'integer',
            'last_hit_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public static function normalizePath(string $path): string
    {
        $path = '/'.trim((string) parse_url(trim($path), PHP_URL_PATH), '/');

        return $path === '/' ? '/' : rtrim($path, '/');
    }

    public function setFromPathAttribute(?string $value): void
    {
        $this->attributes['from_path'] = $value === null ? null : self::normalizePath($value);
    }

    /**
     * Active redirect for a request path, or null.
     */
    public static function findForPath(string $path): ?self
    {
        return static::query()->active()->where('from_path', self::normalizePath($path))->first();
    }

    public function registerHit(): void
    {
        static::query()->whereKey($this->getKey())->increment('hits', 1, ['last_hit_at' => now()]);
    }
}
