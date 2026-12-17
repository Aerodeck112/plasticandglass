<?php

namespace App\Models;

use App\Enums\AiChannel;
use App\Enums\AiConversationStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * AI assistant conversation (public visitor chat or admin assistant). `uuid` is generated automatically and used as route key.
 *
 * Table: `ai_conversations`
 */
class AiConversation extends Model
{
    use HasFactory;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'channel' => 'public',
        'status' => 'open',
    ];

    protected $fillable = [
        'uuid',
        'channel',
        'session_hash',
        'user_id',
        'lead_id',
        'status',
        'visitor_name',
        'visitor_email',
        'visitor_phone',
        'handoff_at',
        'assigned_to',
        'meta',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => AiChannel::class,
            'status' => AiConversationStatus::class,
            'handoff_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Lead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    protected static function booted(): void
    {
        static::creating(function (AiConversation $conversation): void {
            $conversation->uuid = $conversation->uuid ?: (string) Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * @return HasMany<AiMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class, 'conversation_id')->orderBy('id');
    }
}
