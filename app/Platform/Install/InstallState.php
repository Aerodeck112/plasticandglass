<?php

namespace App\Platform\Install;

use App\Platform\Support\EnvWriter;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * On-disk installer state: lock file, one-time access token and the (encrypted) wizard data.
 * Nothing here needs the database or the session tables.
 */
class InstallState
{
    public const STEPS = ['requirements', 'database', 'site', 'admin', 'mail', 'run', 'cron', 'finish'];

    /** @var array<string, mixed>|null */
    protected ?array $data = null;

    public function enforced(): bool
    {
        return (bool) config('platform.install.enforce', true);
    }

    public function lockPath(): string
    {
        return (string) config('platform.installed_lock', storage_path('app/installed.lock'));
    }

    public function tokenPath(): string
    {
        return (string) config('platform.install.token_file', storage_path('app/install-token.txt'));
    }

    public function statePath(): string
    {
        return (string) config('platform.install.state_file', storage_path('app/install-state.json'));
    }

    public function envPath(): string
    {
        return (string) (config('platform.install.env_path') ?: base_path('.env'));
    }

    public function isInstalled(): bool
    {
        return is_file($this->lockPath());
    }

    /**
     * The access token; generated (and written outside the web root) on first use.
     */
    public function token(): string
    {
        $path = $this->tokenPath();

        if (is_file($path)) {
            $token = trim((string) file_get_contents($path));

            if (strlen($token) >= 32) {
                return $token;
            }
        }

        $token = bin2hex(random_bytes(20));
        EnvWriter::atomicWrite($path, $token."\n", 0600);

        return $token;
    }

    public function verifyToken(?string $input): bool
    {
        $input = preg_replace('/\s+/', '', (string) $input);

        return $input !== '' && hash_equals($this->token(), (string) $input);
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        if ($this->data !== null) {
            return $this->data;
        }

        $path = $this->statePath();

        if (! is_file($path)) {
            return $this->data = [];
        }

        try {
            $decoded = json_decode(Crypt::decryptString(trim((string) file_get_contents($path))), true, 32, JSON_THROW_ON_ERROR);

            return $this->data = is_array($decoded) ? $decoded : [];
        } catch (Throwable) {
            // APP_KEY changed or file corrupted: start over rather than crash.
            return $this->data = [];
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->all(), $key, $default);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function put(array $values): void
    {
        $data = $this->all();

        foreach ($values as $key => $value) {
            data_set($data, $key, $value);
        }

        $this->data = $data;

        EnvWriter::atomicWrite(
            $this->statePath(),
            Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
            0600,
        );
    }

    public function completed(string $step): bool
    {
        return (bool) $this->get('done.'.$step, false);
    }

    public function complete(string $step): void
    {
        $this->put(['done.'.$step => true]);
    }

    /**
     * First wizard step that is not completed yet.
     */
    public function currentStep(): string
    {
        foreach (self::STEPS as $step) {
            if (! $this->completed($step)) {
                return $step;
            }
        }

        return 'finish';
    }

    public function canAccess(string $step): bool
    {
        $target = array_search($step, self::STEPS, true);
        $current = array_search($this->currentStep(), self::STEPS, true);

        return $target !== false && $target <= $current;
    }

    /**
     * Write the lock and remove every installer secret from disk.
     */
    public function lock(): void
    {
        EnvWriter::atomicWrite($this->lockPath(), json_encode([
            'installed_at' => date('c'),
            'version' => (string) config('platform.version'),
        ], JSON_PRETTY_PRINT)."\n", 0644);

        @unlink($this->tokenPath());
        @unlink($this->statePath());
        $this->data = [];
    }
}
