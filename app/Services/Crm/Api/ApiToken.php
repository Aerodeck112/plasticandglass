<?php

namespace App\Services\Crm\Api;

use App\Models\User;
use App\Support\Tokens;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Personal REST API token. Only the sha256 hash is stored; the plain token is shown once when it is created.
 * `abilities` is a list of permission names the token is limited to (["*"] / null = everything the user may do).
 *
 * Table: `api_tokens`
 */
class ApiToken extends Model
{
    protected $table = 'api_tokens';

    protected $hidden = ['token_hash'];

    protected $fillable = ['user_id', 'name', 'token_hash', 'abilities', 'last_used_at', 'expires_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'abilities' => 'array',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  array<int, string>|null  $abilities
     * @return array{0: self, 1: string} [model, plain token]
     */
    public static function issue(User $user, string $name, ?array $abilities = null, ?DateTimeInterface $expiresAt = null): array
    {
        $plain = 'pg_'.Tokens::generate(32);

        $token = static::query()->create([
            'user_id' => $user->getKey(),
            'name' => $name,
            'token_hash' => Tokens::hash($plain),
            'abilities' => $abilities ?: ['*'],
            'expires_at' => $expiresAt,
        ]);

        return [$token, $plain];
    }

    public static function findValid(?string $plain): ?self
    {
        if (blank($plain)) {
            return null;
        }

        $token = static::query()->where('token_hash', Tokens::hash($plain))->first();

        if (! $token || ! Tokens::verify($plain, $token->token_hash) || $token->isExpired()) {
            return null;
        }

        return $token;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function allows(string $ability): bool
    {
        $abilities = (array) ($this->abilities ?? ['*']);

        return in_array('*', $abilities, true) || in_array($ability, $abilities, true);
    }
}
