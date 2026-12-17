<?php

namespace App\Console\Commands\Platform;

use App\Platform\Cron\CronRecorder;
use Illuminate\Console\Command;

class CronPruneCommand extends Command
{
    protected $signature = 'platform:cron:prune';

    protected $description = 'Delete old rows from cron_runs (heartbeats and finished task runs)';

    public function handle(CronRecorder $recorder): int
    {
        $this->line('Rânduri șterse: '.$recorder->prune());

        return self::SUCCESS;
    }
}
