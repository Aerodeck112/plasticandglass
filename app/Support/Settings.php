<?php

namespace App\Support;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Runtime settings stored in the `settings` table (group + key, JSON-encoded value).
 *
 * - Keys use dot notation: "<group>.<key>", e.g. "company.phone". The key part may itself contain dots.
 * - Values are JSON-encoded; rows flagged is_encrypted are additionally wrapped with Crypt::encryptString().
 * - All rows are cached (raw, i.e. encrypted values stay encrypted in the cache) and the cache is busted on write.
 * - Reading never throws when the table / cache store is not available yet (the installer runs before migrations).
 *
 * Groups in use: company, site, seo, mail, ai, analytics, gdpr, b2b, backup, security.
 */
class Settings
{
    /** @var array<string, array{value: ?string, is_encrypted: bool}>|null */
    protected ?array $loaded = null;

    public function get(string $key, mixed $default = null): mixed
    {
        $row = $this->rows()[$key] ?? null;

        if ($row === null) {
            return $default;
        }

        $value = $this->decode($row['value'], $row['is_encrypted']);

        return ($value === null || $value === '') ? $default : $value;
    }

    public function has(string $key): bool
    {
        return $this->get($key) !== null;
    }

    /**
     * Whether a row exists for the key (even with a blank value).
     */
    public function exists(string $key): bool
    {
        return array_key_exists($key, $this->rows());
    }

    public function isEncrypted(string $key): bool
    {
        return (bool) ($this->rows()[$key]['is_encrypted'] ?? false);
    }

    /**
     * Store a value. $encrypted = null keeps the current flag of an existing row (false for new rows).
     */
    public function set(string $key, mixed $value, ?bool $encrypted = null): void
    {
        [$group, $name] = $this->split($key);

        $encrypted ??= $this->isEncrypted($key);

        $encoded = $value === null ? null : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        if ($encrypted && $encoded !== null) {
            $encoded = Crypt::encryptString($encoded);
        }

        $now = now();
        $query = DB::table('settings')->where('group', $group)->where('key', $name);

        if ($query->exists()) {
            $query->update(['value' => $encoded, 'is_encrypted' => $encrypted, 'updated_at' => $now]);
        } else {
            DB::table('settings')->insert([
                'group' => $group,
                'key' => $name,
                'value' => $encoded,
                'is_encrypted' => $encrypted,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $this->flush();
    }

    /**
     * Store a secret (SMTP password, API key …) encrypted at rest.
     */
    public function setEncrypted(string $key, mixed $value): void
    {
        $this->set($key, $value, true);
    }

    /**
     * Store several values at once: ['company.phone' => '…', 'company.email' => '…'].
     *
     * @param  array<string, mixed>  $values
     */
    public function setMany(array $values, ?bool $encrypted = null): void
    {
        foreach ($values as $key => $value) {
            $this->set($key, $value, $encrypted);
        }
    }

    /**
     * Create the key with a default value only when no row exists yet (used by idempotent seeders).
     */
    public function setDefault(string $key, mixed $value, bool $encrypted = false): bool
    {
        if ($this->exists($key)) {
            return false;
        }

        $this->set($key, $value, $encrypted);

        return true;
    }

    public function forget(string $key): void
    {
        [$group, $name] = $this->split($key);

        DB::table('settings')->where('group', $group)->where('key', $name)->delete();

        $this->flush();
    }

    /**
     * All values of a group, keyed by the key without the group prefix.
     * Encrypted values are excluded unless $withEncrypted is true.
     *
     * @return array<string, mixed>
     */
    public function group(string $group, bool $withEncrypted = false): array
    {
        $out = [];

        foreach ($this->rows() as $key => $row) {
            if (! str_starts_with($key, $group.'.')) {
                continue;
            }

            if ($row['is_encrypted'] && ! $withEncrypted) {
                continue;
            }

            $out[substr($key, strlen($group) + 1)] = $this->decode($row['value'], $row['is_encrypted']);
        }

        return $out;
    }

    /**
     * Drop the cached copy (called automatically after every write).
     */
    public function flush(): void
    {
        $this->loaded = null;

        try {
            $this->cache()->forget($this->cacheKey());
        } catch (Throwable) {
            // Cache store not available yet (e.g. database cache before migrations) – nothing to bust.
        }
    }

    /**
     * @return array<string, array{value: ?string, is_encrypted: bool}>
     */
    protected function rows(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }

        try {
            $cached = $this->cache()->get($this->cacheKey());

            if (is_array($cached)) {
                return $this->loaded = $cached;
            }
        } catch (Throwable) {
            // fall through to the database
        }

        try {
            $rows = [];

            foreach (DB::table('settings')->get(['group', 'key', 'value', 'is_encrypted']) as $row) {
                $rows[$row->group.'.'.$row->key] = [
                    'value' => $row->value,
                    'is_encrypted' => (bool) $row->is_encrypted,
                ];
            }
        } catch (Throwable) {
            // Table (or database) missing: behave as "no settings" and do not cache/memoise the failure.
            return [];
        }

        try {
            $this->cache()->forever($this->cacheKey(), $rows);
        } catch (Throwable) {
            // ignore – still memoised for this request
        }

        return $this->loaded = $rows;
    }

    protected function decode(?string $raw, bool $encrypted): mixed
    {
        if ($raw === null) {
            return null;
        }

        try {
            if ($encrypted) {
                $raw = Crypt::decryptString($raw);
            }

            return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            // Wrong APP_KEY or corrupted row: treat as not set rather than crash every page.
            return null;
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function split(string $key): array
    {
        $parts = explode('.', $key, 2);

        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            throw new \InvalidArgumentException("Setting key [{$key}] must be in the form 'group.key'.");
        }

        return [$parts[0], $parts[1]];
    }

    protected function cache(): CacheRepository
    {
        return Cache::store();
    }

    protected function cacheKey(): string
    {
        return (string) config('platform.settings_cache_key', 'platform.settings.all');
    }
}
