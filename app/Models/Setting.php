<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Raw settings row. Read/write through App\Support\Settings (settings() helper) – this model exists for admin listings only.
 * `value` is JSON-encoded and, when `is_encrypted`, wrapped with Crypt; never expose it directly.
 *
 * Table: `settings`
 */
class Setting extends Model
{
    use HasFactory;

    protected $hidden = ['value'];

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_encrypted' => false,
    ];

    protected $fillable = [
        'group',
        'key',
        'value',
        'is_encrypted',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_encrypted' => 'boolean',
        ];
    }
}
