<?php

namespace App\Console\Commands\System;

use App\Enums\CronRunStatus;
use App\Models\CronRun;
use App\Services\Gdpr\RetentionPolicy;
use Illuminate\Console\Command;
use Throwable;

/**
 * Applies the GDPR retention periods. Scheduled daily (routes/schedule/system.php); the scheduled run does nothing
 * unless automatic retention is enabled in Sistem → Setări → GDPR. `--dry-run` only counts.
 */
class ApplyGdprRetention extends Command
{
    protected $signature = 'gdpr:apply-retention
        {--dry-run : Only report how many rows would be deleted}
        {--force : Run even when automatic retention is disabled in the settings}';

    protected $description = 'Șterge datele mai vechi decât perioadele de retenție GDPR configurate';

    public function handle(RetentionPolicy $policy): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $started = microtime(true);

        $run = rescue(fn () => CronRun::query()->create([
            'command' => 'gdpr:apply-retention'.($dryRun ? ' --dry-run' : ''),
            'status' => CronRunStatus::Running,
            'started_at' => now(),
        ]), null, false);

        try {
            if (! $dryRun && ! $this->option('force') && ! $policy->isEnabled()) {
                $message = __('system.retention.disabled');
                $this->warn($message);
                $this->finish($run, CronRunStatus::Success, $started, $message);

                return self::SUCCESS;
            }

            $counts = $policy->apply($dryRun);

            $lines = [];

            foreach ($counts as $rule => $count) {
                $lines[] = __('system.retention.rules.'.$rule).': '.$count;
            }

            $summary = ($dryRun ? __('system.retention.dry_run_prefix') : __('system.retention.applied_prefix')).' '.implode('; ', $lines);

            $this->info($summary);
            $this->finish($run, CronRunStatus::Success, $started, $summary);

            if (! $dryRun) {
                audit('gdpr.retention_applied', null, ['counts' => $counts]);
            }

            return self::SUCCESS;
        } catch (Throwable $e) {
            report($e);
            $this->error($e->getMessage());
            $this->finish($run, CronRunStatus::Failed, $started, $e->getMessage());

            return self::FAILURE;
        }
    }

    protected function finish(?CronRun $run, CronRunStatus $status, float $started, string $output): void
    {
        rescue(fn () => $run?->update([
            'status' => $status,
            'finished_at' => now(),
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'output' => mb_substr($output, 0, 60000),
        ]), null, false);
    }
}
