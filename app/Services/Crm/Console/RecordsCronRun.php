<?php

namespace App\Services\Crm\Console;

use App\Enums\CronRunStatus;
use App\Models\CronRun;
use Throwable;

/**
 * Records a `cron_runs` row for a scheduled command so the administrator can see whether cron is alive.
 */
trait RecordsCronRun
{
    protected function recorded(callable $callback): int
    {
        $started = microtime(true);
        $run = rescue(fn () => CronRun::query()->create(['command' => $this->getName(), 'status' => CronRunStatus::Running, 'started_at' => now()]), null, false);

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
