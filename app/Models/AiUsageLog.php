<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Token / cost accounting per AI call.
 *
 * Table: `ai_usage_logs`
 */
class AiUsageLog extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'tokens_in' => 0,
        'tokens_out' => 0,
        'cost_estimate' => 0,
        'status' => 'ok',
    ];

    protected $fillable = [
        'feature',
        'provider',
        'model',
        'user_id',
        'tokens_in',
        'tokens_out',
        'cost_estimate',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'tokens_in' => 'integer',
            'tokens_out' => 'integer',
            'cost_estimate' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
