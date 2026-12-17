<?php

namespace App\Models;

use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Public media library item (disk `public`) with responsive WebP variants.
 *
 * Table: `media`
 */
class Media extends Model
{
    use Auditable, HasFactory;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'disk' => 'public',
        'size' => 0,
    ];

    protected $fillable = [
        'disk',
        'path',
        'filename',
        'mime',
        'size',
        'width',
        'height',
        'alt',
        'title',
        'variants',
        'folder',
        'uploaded_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'variants' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * Public URL of the original file.
     */
    public function getUrlAttribute(): ?string
    {
        return $this->path ? Storage::disk($this->disk ?: 'public')->url($this->path) : null;
    }

    /**
     * Public URL of a variant (e.g. "webp_960"), falling back to the original.
     */
    public function variantUrl(string $key): ?string
    {
        $path = $this->variants[$key] ?? null;

        return $path ? Storage::disk($this->disk ?: 'public')->url($path) : $this->url;
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }
}
