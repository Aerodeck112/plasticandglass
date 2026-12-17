<?php

namespace App\Models;

use App\Enums\AiMessageRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Message inside an AI conversation.
 *
 * Table: `ai_messages`
 */
class AiMessage extends Model
{
    use HasFactory;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'flagged' => false,
    ];

    protected $fillable = [
        'conversation_id',
        'role',
        'content',
        'tokens_in',
        'tokens_out',
        'flagged',
        'meta',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => AiMessageRole::class,
            'tokens_in' => 'integer',
            'tokens_out' => 'integer',
            'flagged' => 'boolean',
            'meta' => 'array',
        ];
    }

    /**
     * @return BelongsTo<AiConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class);
    }
}
