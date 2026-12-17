<?php

namespace App\Models;

use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Customer testimonial. The table starts EMPTY and is never seeded: only real, verifiable testimonials may be entered by the company.
 * (The factory exists for automated tests only.)
 *
 * Table: `testimonials`
 */
class Testimonial extends Model
{
    use Auditable, HasFactory;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_verified' => false,
        'is_published' => false,
    ];

    protected $fillable = [
        'author_name',
        'content',
        'rating',
        'source',
        'source_url',
        'is_verified',
        'is_published',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'is_verified' => 'boolean',
            'is_published' => 'boolean',
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }
}
