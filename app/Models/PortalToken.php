<?php

namespace App\Models;

use App\Support\Tokens;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Hashed magic-link token for the client portal. Use PortalToken::issue() / PortalToken::findValid();
 * the plain token is never stored.
 *
 * Table: `portal_tokens`
 */
class PortalToken extends Model
{
    use HasFactory;

    protected $hidden = ['token_hash'];

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'purpose' => 'portal_access',
    ];

    protected $fillable = [
        'customer_id',
        'subject_type',
        'subject_id',
        'token_hash',
        'purpose',
        'expires_at',
        'last_used_at',
        'revoked_at',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Create a token for a customer. Returns [PortalToken, plain token].
     * $expiresAt defaults to now + config('platform.portal.token_ttl_days').
     *
     * @return array{0: PortalToken, 1: string}
     */
    public static function issue(Customer $customer, string $purpose = 'portal_access', ?DateTimeInterface $expiresAt = null, ?Model $subject = null, ?User $by = null): array
    {
        $plain = Tokens::generate();

        $token = static::query()->create([
            'customer_id' => $customer->getKey(),
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'token_hash' => Tokens::hash($plain),
            'purpose' => $purpose,
            'expires_at' => $expiresAt ?? now()->addDays((int) config('platform.portal.token_ttl_days', 30)),
            'created_by' => $by?->getKey() ?? auth()->id(),
        ]);

        return [$token, $plain];
    }

    /**
     * Resolve a plain token to a usable (not expired, not revoked) record, optionally for a given purpose.
     */
    public static function findValid(?string $plain, ?string $purpose = null): ?self
    {
        if (blank($plain)) {
            return null;
        }

        $token = static::query()->where('token_hash', Tokens::hash($plain))->first();

        if (! $token || ! Tokens::verify($plain, $token->token_hash) || ! $token->isValid()) {
            return null;
        }

        return ($purpose === null || $token->purpose === $purpose) ? $token : null;
    }

    public function isValid(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function markUsed(): void
    {
        $this->forceFill(['last_used_at' => now()])->save();
    }

    public function revoke(): void
    {
        $this->forceFill(['revoked_at' => now()])->save();
    }

    public function scopeValid(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
