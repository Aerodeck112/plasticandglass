<?php

namespace App\Models;

use App\Enums\AttachmentCategory;
use App\Enums\UploadedVia;
use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/**
 * Private file attached to a record. Lives on the `private` disk and is only served through authorised controllers.
 * `category` is an AttachmentCategory value or a claim_document_types.key (plain string, not cast).
 *
 * Table: `attachments`
 */
class Attachment extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'disk' => 'private',
        'size' => 0,
        'category' => 'other',
        'uploaded_via' => 'admin',
        'is_customer_visible' => false,
    ];

    protected $fillable = [
        'attachable_type',
        'attachable_id',
        'disk',
        'path',
        'original_name',
        'mime',
        'size',
        'sha256',
        'category',
        'uploaded_by',
        'uploaded_via',
        'is_customer_visible',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'uploaded_via' => UploadedVia::class,
            'is_customer_visible' => 'boolean',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * @return HasMany<DocumentExtraction, $this>
     */
    public function extractions(): HasMany
    {
        return $this->hasMany(DocumentExtraction::class);
    }

    public function scopeCategory(Builder $query, string|AttachmentCategory $category): Builder
    {
        return $query->where('category', $category instanceof AttachmentCategory ? $category->value : $category);
    }

    /**
     * Label of the category: standard category label, claim document type name, or the raw key.
     */
    public function getCategoryLabelAttribute(): string
    {
        $standard = AttachmentCategory::tryFrom((string) $this->category);

        if ($standard) {
            return $standard->label();
        }

        return ClaimDocumentType::query()->where('key', $this->category)->value('name') ?? (string) $this->category;
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }

    public function existsOnDisk(): bool
    {
        return Storage::disk($this->disk ?: 'private')->exists($this->path);
    }
}
