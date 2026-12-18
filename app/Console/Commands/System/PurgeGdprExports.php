<?php

namespace App\Console\Commands\System;

use App\Enums\CronRunStatus;
use App\Platform\Cron\CronRecorder;
use App\Services\Gdpr\PersonalDataExporter;
use Illuminate\Console\Command;

/**
 * Deletes personal-data export archives older than PersonalDataExporter::RETENTION_DAYS (7 days).
 */
class PurgeGdprExports extends Command
{
    protected $signature = 'gdpr:purge-exports {--all : Delete every export archive, not only the expired ones}';

    protected $description = 'Șterge arhivele de export GDPR expirate (după 7 zile)';

    public function handle(PersonalDataExporter $exporter): int
    {
        $started = microtime(true);
        $deleted = $exporter->purgeExpired(all: (bool) $this->option('all'));
        $message = __('system.retention.exports_purged', ['count' => $deleted]);

        // The scheduler's own row when started by the scheduler, a new one when run manually (one run = one row).
        rescue(fn () => CronRecorder::open('gdpr:purge-exports')?->update([
            'status' => CronRunStatus::Success,
            'finished_at' => now(),
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'output' => $message,
        ]), null, false);

        if ($deleted > 0) {
            audit('gdpr.exports_purged', null, ['count' => $deleted]);
        }

        $this->info($message);

        return self::SUCCESS;
    }
}
