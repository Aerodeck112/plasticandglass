<?php

namespace App\Models;

use App\Enums\EmailCampaignStatus;
use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * E-mail campaign. Always created as draft; sending requires explicit approval (approved_by / approved_at).
 *
 * Table: `email_campaigns`
 */
class EmailCampaign extends Model
{
    use Auditable, HasFactory;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
        'ai_generated' => false,
    ];

    protected $fillable = [
        'name',
        'subject',
        'preheader',
        'from_name',
        'from_email',
        'template_id',
        'html',
        'text',
        'list_id',
        'segment',
        'status',
        'scheduled_at',
        'approved_by',
        'approved_at',
        'started_at',
        'finished_at',
        'created_by',
        'ai_generated',
        'stats',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'segment' => 'array',
            'status' => EmailCampaignStatus::class,
            'scheduled_at' => 'datetime',
            'approved_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'ai_generated' => 'boolean',
            'stats' => 'array',
        ];
    }

    /**
     * @return BelongsTo<EmailTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(EmailTemplate::class);
    }

    /**
     * @return BelongsTo<EmailList, $this>
     */
    public function emailList(): BelongsTo
    {
        return $this->belongsTo(EmailList::class, 'list_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<EmailSend, $this>
     */
    public function sends(): HasMany
    {
        return $this->hasMany(EmailSend::class, 'campaign_id');
    }

    public function isApproved(): bool
    {
        return $this->approved_at !== null && $this->approved_by !== null;
    }

    /**
     * A campaign may only be dispatched after explicit admin approval.
     */
    public function canBeSent(): bool
    {
        return $this->isApproved() && in_array($this->status, [EmailCampaignStatus::Approved, EmailCampaignStatus::Scheduled, EmailCampaignStatus::Sending], true);
    }
}
