<?php

namespace App\Services\System;

use App\Models\User;
use Illuminate\Auth\Events\Attempting;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Account lockout for the admin login, on top of Filament's built-in limiter.
 *
 * Filament's Login page only limits to 5 submissions / minute per IP (livewire-rate-limiting). This adds a
 * lockout per (e-mail + IP) pair and a wider one per e-mail (distributed guessing), configurable in
 * Sistem → Setări → Securitate, and writes failed logins / lockouts to the audit log.
 *
 * Wired through auth events (see SystemServiceProvider) so no login page override is needed:
 *  - Attempting → refuse (ValidationException) while locked,
 *  - Failed     → count + audit `auth.failed`, audit `auth.lockout` when the limit is reached,
 *  - Login      → clear the (e-mail + IP) counter.
 */
class LoginThrottle
{
    public const DEFAULT_MAX_ATTEMPTS = 5;

    public const DEFAULT_LOCKOUT_MINUTES = 15;

    /** The per-e-mail (any IP) limit is this many times the per-pair limit. */
    public const GLOBAL_FACTOR = 4;

    public function maxAttempts(): int
    {
        return max(3, (int) settings('security.login_max_attempts', self::DEFAULT_MAX_ATTEMPTS));
    }

    public function lockoutSeconds(): int
    {
        return max(1, (int) settings('security.login_lockout_minutes', self::DEFAULT_LOCKOUT_MINUTES)) * 60;
    }

    public function handleAttempting(Attempting $event): void
    {
        $email = $this->email($event->credentials);

        if ($email === null) {
            return;
        }

        $seconds = max(
            $this->remaining($this->pairKey($email), $this->maxAttempts()),
            $this->remaining($this->emailKey($email), $this->maxAttempts() * self::GLOBAL_FACTOR),
        );

        if ($seconds <= 0) {
            return;
        }

        $message = __('system.auth.locked', ['minutes' => (int) ceil($seconds / 60)]);

        // `data.email` is the Filament login field; `email` covers any classic form using the same guard.
        throw ValidationException::withMessages(['data.email' => $message, 'email' => $message]);
    }

    public function handleFailed(Failed $event): void
    {
        $email = $this->email($event->credentials);

        if ($email === null) {
            return;
        }

        $decay = $this->lockoutSeconds();
        $pairHits = RateLimiter::hit($this->pairKey($email), $decay);
        $emailHits = RateLimiter::hit($this->emailKey($email), $decay);

        $user = $event->user instanceof User ? $event->user : null;

        audit('auth.failed', $user, ['email' => $email, 'attempt' => $pairHits, 'known_account' => $user !== null]);

        if ($pairHits === $this->maxAttempts() || $emailHits === $this->maxAttempts() * self::GLOBAL_FACTOR) {
            audit('auth.lockout', $user, ['email' => $email, 'minutes' => (int) ($decay / 60)]);

            event(new Lockout(request()));
        }
    }

    public function handleLogin(Login $event): void
    {
        $email = $event->user instanceof User ? Str::lower((string) $event->user->email) : null;

        if ($email) {
            RateLimiter::clear($this->pairKey($email));
            RateLimiter::clear($this->emailKey($email));
        }
    }

    /**
     * Manually lift a lockout (used by the "Deblochează autentificarea" user action).
     */
    public function clear(string $email): void
    {
        RateLimiter::clear($this->emailKey(Str::lower($email)));
        RateLimiter::clear($this->pairKey(Str::lower($email)));
    }

    public function isLocked(string $email): bool
    {
        $email = Str::lower($email);

        return $this->remaining($this->pairKey($email), $this->maxAttempts()) > 0
            || $this->remaining($this->emailKey($email), $this->maxAttempts() * self::GLOBAL_FACTOR) > 0;
    }

    protected function remaining(string $key, int $max): int
    {
        return RateLimiter::tooManyAttempts($key, $max) ? max(1, RateLimiter::availableIn($key)) : 0;
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    protected function email(array $credentials): ?string
    {
        $email = $credentials['email'] ?? null;

        return is_string($email) && $email !== '' ? Str::lower(Str::limit(trim($email), 255, '')) : null;
    }

    protected function pairKey(string $email): string
    {
        return 'login-lock:'.sha1($email.'|'.(request()->ip() ?? 'cli'));
    }

    protected function emailKey(string $email): string
    {
        return 'login-lock-all:'.sha1($email);
    }
}
