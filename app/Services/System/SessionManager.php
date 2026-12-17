<?php

namespace App\Services\System;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Active sessions of back-office users, read from the `sessions` table (SESSION_DRIVER=database).
 * With another session driver the list is empty and `isSupported()` is false; deactivating a user still
 * locks them out because every panel request re-checks User::canAccessPanel().
 */
class SessionManager
{
    public function isSupported(): bool
    {
        try {
            return config('session.driver') === 'database' && Schema::hasTable($this->table());
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return Collection<int, array{id: string, key: string, ip: ?string, user_agent: ?string, device: string, last_activity: Carbon, is_current: bool}>
     */
    public function forUser(User $user): Collection
    {
        if (! $this->tableExists()) {
            return collect();
        }

        $currentId = $this->currentSessionId();

        return DB::table($this->table())
            ->where('user_id', $user->getKey())
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn (object $row): array => [
                'id' => (string) $row->id,
                // Never expose the real session id to the browser: actions use this keyed hash.
                'key' => $this->publicKey((string) $row->id),
                'ip' => $row->ip_address,
                'user_agent' => $row->user_agent,
                'device' => $this->describeAgent($row->user_agent),
                'last_activity' => Carbon::createFromTimestamp((int) $row->last_activity, config('app.timezone')),
                'is_current' => $currentId !== null && hash_equals($currentId, (string) $row->id),
            ]);
    }

    public function countForUser(User $user): int
    {
        return $this->tableExists() ? DB::table($this->table())->where('user_id', $user->getKey())->count() : 0;
    }

    /**
     * Revoke one session identified by its public key. Returns false when it does not belong to the user.
     */
    public function revoke(User $user, string $key): bool
    {
        $session = $this->forUser($user)->first(fn (array $s): bool => hash_equals($s['key'], $key));

        if (! $session) {
            return false;
        }

        DB::table($this->table())->where('id', $session['id'])->where('user_id', $user->getKey())->delete();

        audit('user.session_revoked', $user, ['ip' => $session['ip']]);

        return true;
    }

    /**
     * Revoke every session of the user (optionally keeping the caller's current one). Also rotates the
     * remember-me token so "remember me" cookies stop working.
     */
    public function revokeAll(User $user, bool $exceptCurrent = false): int
    {
        $count = 0;

        if ($this->tableExists()) {
            $query = DB::table($this->table())->where('user_id', $user->getKey());

            if ($exceptCurrent && ($current = $this->currentSessionId())) {
                $query->where('id', '!=', $current);
            }

            $count = $query->delete();
        }

        if (! $exceptCurrent) {
            $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
        }

        audit('user.sessions_revoked', $user, ['count' => $count, 'except_current' => $exceptCurrent]);

        return $count;
    }

    public function publicKey(string $sessionId): string
    {
        return hash_hmac('sha256', $sessionId, (string) config('app.key'));
    }

    public function describeAgent(?string $agent): string
    {
        if (blank($agent)) {
            return __('system.sessions.unknown_device');
        }

        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') || str_contains($agent, 'Opera') => 'Opera',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => null,
        };

        $os = match (true) {
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Mac OS') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return trim(implode(' · ', array_filter([$browser, $os]))) ?: Str::limit($agent, 60);
    }

    protected function currentSessionId(): ?string
    {
        try {
            return request()->hasSession() ? request()->session()->getId() : null;
        } catch (Throwable) {
            return null;
        }
    }

    protected function table(): string
    {
        return (string) config('session.table', 'sessions');
    }

    protected function tableExists(): bool
    {
        try {
            return Schema::hasTable($this->table());
        } catch (Throwable) {
            return false;
        }
    }
}
