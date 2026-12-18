<?php

namespace App\Services\Crm\Console;

use App\Enums\CronRunStatus;
use App\Platform\Cron\CronRecorder;
use Throwable;

/**
 * Records the command's run (status, duration, summary) in `cron_runs` so the administrator can see whether cron is alive.
 */
trait RecordsCronRun
{
    protected function recorded(callable $callback): int
    {
        $started = microtime(true);
        // The scheduler's own row when started by the scheduler, a new one when run manually (one run = one row).
        $run = CronRecorder::open((string) $this->getName());

        try {
            $output = (string) $callback();
            $status = CronRunStatus::Success;
            $code = self::SUCCESS;
        } catch (Throwable $e) {
            report($e);
            $output = $e->getMessage();
            $status = CronRunStatus::Failed;
            $code = self::FAILURE;
        }

        $this->line($output);

        rescue(fn () => $run?->forceFill([
            'status' => $status,
            'finished_at' => now(),
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'output' => mb_substr($output, 0, 2000),
        ])->save(), null, false);

        return $code;
    }
}
