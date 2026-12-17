<?php

namespace App\Console\Commands\Platform;

use App\Platform\Cron\InProcessScheduler;
use Illuminate\Console\Command;

class CronCommand extends Command
{
    protected $signature = 'platform:cron';

    protected $description = 'Run due scheduled tasks inside this process (for hosts where proc_open() is disabled and schedule:run cannot start child processes)';

    public function handle(InProcessScheduler $scheduler): int
    {
        $result = $scheduler->run(microtime(true) + 55, 'cli-inprocess');

        $this->line(sprintf('rulate: %d, eșuate: %d, omise: %d', count($result['ran']), count($result['failed']), count($result['skipped'])));

        return $result['failed'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
