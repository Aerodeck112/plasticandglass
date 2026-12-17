<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Global do-not-email list (unsubscribes, bounces, complaints, manual). Checked before every marketing send.
 *
 * Table: `email_suppressions`
 */
class EmailSuppression extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'email',
        'reason',
        'source',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function setEmailAttribute(?string $value): void
    {
        $this->attributes['email'] = mb_strtolower(trim((string) $value));
    }

    public static function isSuppressed(?string $email): bool
    {
        return filled($email) && static::query()->where('email', mb_strtolower(trim((string) $email)))->exists();
    }

    /**
     * Add an address to the suppression list (idempotent).
     */
    public static function suppress(string $email, ?string $reason = null, ?string $source = null): self
    {
        return static::query()->firstOrCreate(
            ['email' => mb_strtolower(trim($email))],
            ['reason' => $reason, 'source' => $source],
        );
    }
}
