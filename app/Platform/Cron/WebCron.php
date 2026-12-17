<?php

namespace App\Platform\Cron;

use App\Support\Settings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Web-cron fallback for hosts without CLI cron: GET /cron/{secret}.
 * The secret is generated at install time; only its SHA-256 hash is stored (settings
 * `security.web_cron_secret_hash`). Runs the due scheduled tasks in-process and then drains the
 * queue inside a strict time limit. A cache lock prevents overlapping runs.
 */
class WebCron
{
    public const SETTING = 'security.web_cron_secret_hash';

    public function __construct(protected Settings $settings, protected InProcessScheduler $scheduler) {}

    public static function generateSecret(): string
    {
        return bin2hex(random_bytes(24));
    }

    public function storeSecret(string $secret): void
    {
        $this->settings->set(self::SETTING, hash('sha256', $secret));
    }

    public function isConfigured(): bool
    {
        return is_string($this->settings->get(self::SETTING));
    }

    public function verify(string $secret): bool
    {
        $hash = $this->settings->get(self::SETTING);

        return is_string($hash) && $hash !== '' && strlen($secret) >= 32 && hash_equals($hash, hash('sha256', $secret));
    }

    /**
     * @return array{status: string, ran?: int, failed?: int, queue?: string}
     */
    public function run(): array
    {
        $limit = max(10, (int) config('platform.cron.web_time_limit', 45));
        $maxExecution = (int) ini_get('max_execution_time');

        if ($maxExecution > 0) {
            $limit = max(5, min($limit, $maxExecution - 5));
        }

        @set_time_limit($limit + 15);
        @ignore_user_abort(true);

        $lock = Cache::lock('platform:web-cron', $limit + 30);

        if (! $lock->get()) {
            return ['status' => 'busy'];
        }

        $deadline = microtime(true) + $limit;

        try {
            $result = $this->scheduler->run($deadline, 'web', ['queue:work']); // the queue is drained below with the remaining time
            $queue = 'skipped';
            $remaining = (int) floor($deadline - microtime(true));

            if ($remaining >= 5 && config('queue.default') !== 'sync') {
                try {
                    Artisan::call('queue:work', ['--stop-when-empty' => true, '--max-time' => $remaining - 2, '--tries' => 3, '--sleep' => 0]);
                    $queue = 'drained';
                } catch (Throwable $e) {
                    report($e);
                    $queue = 'error';
                }
            }

            return ['status' => 'ok', 'ran' => count($result['ran']), 'failed' => count($result['failed']), 'queue' => $queue];
        } finally {
            $lock->release();
        }
    }
}
