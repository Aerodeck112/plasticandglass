<?php

namespace App\Models;

use App\Enums\FormSubmissionStatus;
use App\Support\Concerns\HasAttachments;
use App\Support\ReferenceNumber;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stored public form submission. `reference` (PG-C-YYYY-NNNNNN) is set automatically. IP is stored only as a keyed hash.
 *
 * Table: `form_submissions`
 */
class FormSubmission extends Model
{
    use HasAttachments, HasFactory;

    public const UPDATED_AT = null;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'new',
        'consent_marketing' => false,
        'spam_score' => 0,
    ];

    protected $fillable = [
        'reference',
        'form_definition_id',
        'form_key',
        'payload',
        'lead_id',
        'customer_id',
        'status',
        'ip_hash',
        'user_agent',
        'utm',
        'referrer',
        'landing_page',
        'consent_processing_at',
        'consent_marketing',
        'spam_score',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'payload' => 'array',
            'status' => FormSubmissionStatus::class,
            'utm' => 'array',
            'consent_processing_at' => 'datetime',
            'consent_marketing' => 'boolean',
            'spam_score' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<FormDefinition, $this>
     */
    public function formDefinition(): BelongsTo
    {
        return $this->belongsTo(FormDefinition::class);
    }

    /**
     * @return BelongsTo<Lead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    protected static function booted(): void
    {
        static::creating(function (FormSubmission $submission): void {
            $submission->reference = $submission->reference ?: ReferenceNumber::next('request');
        });
    }
}
