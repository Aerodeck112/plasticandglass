<?php

namespace App\Models;

use App\Enums\ConsentType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Append-only proof of a consent / notice (who, what, when, policy version). IP only as keyed hash.
 *
 * Table: `consent_logs`
 */
class ConsentLog extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'granted' => false,
    ];

    protected $fillable = [
        'subject_type',
        'subject_id',
        'email',
        'type',
        'granted',
        'policy_version',
        'ip_hash',
        'user_agent',
        'source',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'type' => ConsentType::class,
            'granted' => 'boolean',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
