<?php

namespace App\Models;

use App\Enums\DocumentExtractionStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * AI/OCR data extracted from an attachment. Extracted data is only a proposal until a human validates it.
 *
 * Table: `document_extractions`
 */
class DocumentExtraction extends Model
{
    use HasFactory;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
    ];

    protected $fillable = [
        'attachment_id',
        'provider',
        'status',
        'extracted',
        'validated',
        'validated_by',
        'validated_at',
        'error',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DocumentExtractionStatus::class,
            'extracted' => 'array',
            'validated' => 'array',
            'validated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Attachment, $this>
     */
    public function attachment(): BelongsTo
    {
        return $this->belongsTo(Attachment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }
}
