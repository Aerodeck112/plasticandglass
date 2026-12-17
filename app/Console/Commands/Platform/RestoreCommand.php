<?php

namespace App\Console\Commands\Platform;

use App\Models\Backup;
use App\Platform\Backup\BackupManager;
use Illuminate\Console\Command;

class RestoreCommand extends Command
{
    protected $signature = 'platform:restore {backup? : Backup id or file name (omit to list)} {--force : Do not ask for confirmation} {--no-safety-backup : Skip the automatic pre-restore backup}';

    protected $description = 'Restore database + files from a backup (disaster recovery from the command line)';

    public function handle(BackupManager $manager): int
    {
        $manager->syncIndex();
        $argument = $this->argument('backup');

        if ($argument === null) {
            $this->table(['ID', 'Fișier', 'Tip', 'Stare', 'Creat'], Backup::query()->latest('id')->limit(30)->get()
                ->map(fn (Backup $b): array => [$b->id, $b->filename, $b->type->value, $b->status->value, (string) $b->created_at])->all());

            return self::SUCCESS;
        }

        $backup = Backup::query()->where('id', is_numeric($argument) ? (int) $argument : 0)->orWhere('filename', (string) $argument)->first();

        if ($backup === null) {
            $this->error('Backup inexistent.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("Restaurați {$backup->filename}? Datele curente vor fi ÎNLOCUITE.")) {
            return self::FAILURE;
        }

        $result = $manager->restore($backup, null, ['safety_backup' => ! $this->option('no-safety-backup')]);

        foreach ($result['steps'] as $step) {
            $this->line(' - '.$step);
        }

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
