<?php

namespace App\Console\Commands\Platform;

use App\Enums\BackupStatus;
use App\Enums\BackupTrigger;
use App\Enums\BackupType;
use App\Platform\Backup\BackupManager;
use Illuminate\Console\Command;

class BackupCommand extends Command
{
    protected $signature = 'platform:backup {--type=full : full | database | files}';

    protected $description = 'Create a backup now (runs to completion)';

    public function handle(BackupManager $manager): int
    {
        $type = BackupType::tryFrom((string) $this->option('type'));

        if ($type === null) {
            $this->error('Tip invalid. Valori: full, database, files.');

            return self::FAILURE;
        }

        $backup = $manager->create($type, BackupTrigger::Manual);

        if ($backup->status !== BackupStatus::Completed) {
            $this->error('Backup eșuat: '.$backup->error);

            return self::FAILURE;
        }

        $this->info(sprintf('Backup creat: %s (%.1f MB, %s)', $manager->path($backup), $backup->size / 1048576, $backup->is_encrypted ? 'criptat' : 'NECRIPTAT'));

        return self::SUCCESS;
    }
}
