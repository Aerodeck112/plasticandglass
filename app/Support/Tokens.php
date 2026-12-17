<?php

namespace App\Support;

/**
 * Opaque random tokens (portal links, public quote links, unsubscribe / tracking links, GDPR verification).
 * Only the sha256 hash is stored; the plain token lives exclusively in the link given to the recipient.
 */
class Tokens
{
    /**
     * A new URL-safe plain token (64 hex chars for the default 32 bytes).
     */
    public static function generate(int $bytes = 32): string
    {
        return bin2hex(random_bytes($bytes));
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    /**
     * Constant-time comparison of a plain token against a stored hash.
     */
    public static function verify(string $plain, ?string $hash): bool
    {
        return is_string($hash) && $hash !== '' && hash_equals($hash, self::hash($plain));
    }

    /**
     * One-way hash for IP addresses / session identifiers (keyed with APP_KEY, so not reversible by lookup).
     */
    public static function fingerprint(?string $value): ?string
    {
        return ($value === null || $value === '') ? null : hash_hmac('sha256', $value, (string) config('app.key'));
    }
}
