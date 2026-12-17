<?php

namespace App\Models;

use App\Enums\EmailSendStatus;
use App\Support\Tokens;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One recipient of a campaign (unique per campaign + contact). `tracking_token` is generated automatically.
 *
 * Table: `email_sends`
 */
class EmailSend extends Model
{
    use HasFactory;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'queued',
    ];

    protected $fillable = [
        'campaign_id',
        'contact_id',
        'email',
        'status',
        'skip_reason',
        'message_id',
        'tracking_token',
        'sent_at',
        'opened_at',
        'clicked_at',
        'error',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => EmailSendStatus::class,
            'sent_at' => 'datetime',
            'opened_at' => 'datetime',
            'clicked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<EmailCampaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(EmailCampaign::class);
    }

    /**
     * @return BelongsTo<EmailContact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(EmailContact::class);
    }

    protected static function booted(): void
    {
        static::creating(function (EmailSend $send): void {
            $send->tracking_token = $send->tracking_token ?: Tokens::generate();
        });
    }
}
