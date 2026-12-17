<?php

namespace App\Console\Commands\Platform;

use App\Enums\BackupStatus;
use App\Enums\BackupTrigger;
use App\Enums\BackupType;
use App\Models\Backup;
use App\Platform\Backup\BackupManager;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Scheduler tick (every minute): continues a running backup for a bounded time slice, or starts
 * the daily automatic backup when it is due (settings backup.schedule_enabled / backup.schedule_time).
 */
class BackupTickCommand extends Command
{
    protected $signature = 'platform:backup:tick';

    protected $description = 'Continue / start the scheduled automatic backup (time-boxed, resumable)';

    public function handle(BackupManager $manager): int
    {
        $budget = (float) config('platform.backup.cron_time_budget', 40);
        $manager->failStale();

        $running = Backup::query()->where('status', BackupStatus::Running->value)->orderBy('id')->first();

        if ($running === null && $this->due()) {
            $type = BackupType::tryFrom((string) settings('backup.schedule_type', 'full')) ?? BackupType::Full;
            $running = $manager->start($type, BackupTrigger::Scheduled);
            $this->line('Backup automat pornit: '.$running->filename);
        }

        if ($running !== null) {
            $finished = $manager->advance($running, $budget);
            $this->line($finished ? 'Backup încheiat: '.$running->refresh()->status->value : 'Backup în curs – continuă la următoarea rulare.');
        }

        return self::SUCCESS;
    }

    protected function due(): bool
    {
        if (! settings('backup.schedule_enabled', false)) {
            return false;
        }

        $time = (string) settings('backup.schedule_time', '03:30');

        if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            $time = '03:30';
        }

        $dueAt = Carbon::today(config('app.timezone'))->setTimeFromTimeString($time);

        if (now()->lt($dueAt)) {
            return false;
        }

        // One scheduled backup per day, whatever its outcome (failures are notified, not retried in a loop).
        return ! Backup::query()->where('trigger', BackupTrigger::Scheduled->value)->where('created_at', '>=', $dueAt->copy()->startOfDay()->utc())->exists();
    }
}
