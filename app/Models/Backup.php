<?php

namespace App\Models;

use App\Enums\BackupStatus;
use App\Enums\BackupTrigger;
use App\Enums\BackupType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Backup archive stored on the private disk.
 *
 * Table: `backups`
 */
class Backup extends Model
{
    use HasFactory;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'disk' => 'private',
        'type' => 'full',
        'trigger' => 'manual',
        'size' => 0,
        'is_encrypted' => false,
        'status' => 'pending',
    ];

    protected $fillable = [
        'filename',
        'disk',
        'path',
        'type',
        'trigger',
        'size',
        'sha256',
        'is_encrypted',
        'status',
        'error',
        'created_by',
        'verified_at',
        'restored_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => BackupType::class,
            'trigger' => BackupTrigger::class,
            'size' => 'integer',
            'is_encrypted' => 'boolean',
            'status' => BackupStatus::class,
            'verified_at' => 'datetime',
            'restored_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
