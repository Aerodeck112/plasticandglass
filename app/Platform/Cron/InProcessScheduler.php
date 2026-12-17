<?php

namespace App\Platform\Cron;

use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/**
 * Runs the due scheduled tasks inside the current PHP process.
 *
 * Laravel's own `schedule:run` starts every `Schedule::command()` in a child process (proc_open),
 * which is frequently disabled on shared hosting and is meaningless from a web request (the PHP
 * binary there is php-fpm/lsphp). This runner executes artisan commands with Artisan::call()
 * instead, honours filters / environments / maintenance mode / withoutOverlapping, and records
 * each run through CronRecorder. Used by `platform:cron` and by the web-cron endpoint.
 */
class InProcessScheduler
{
    public function __construct(protected Application $app, protected CronRecorder $recorder) {}

    /**
     * @param  list<string>  $skipPrefixes  task names (prefixes) the caller handles itself
     * @return array{ran: list<string>, failed: list<string>, skipped: list<string>, out_of_time: bool}
     */
    public function run(?float $deadline = null, string $via = 'cli', array $skipPrefixes = []): array
    {
        /** @var Schedule $schedule */
        $schedule = $this->app->make(Schedule::class);
        $result = ['ran' => [], 'failed' => [], 'skipped' => [], 'out_of_time' => false];

        $this->recorder->heartbeat($via);

        foreach ($schedule->dueEvents($this->app) as $event) {
            /** @var Event $event */
            $name = CronRecorder::describe($event);

            if ($name === CronRecorder::HEARTBEAT || \Illuminate\Support\Str::startsWith($name, $skipPrefixes)) {
                continue;
            }

            if ($deadline !== null && microtime(true) >= $deadline) {
                $result['out_of_time'] = true;
                $result['skipped'][] = $name;

                continue;
            }

            if (! $event->filtersPass($this->app)) {
                $result['skipped'][] = $name;

                continue;
            }

            try {
                $ok = $this->runEvent($event);
                $result[$ok === null ? 'skipped' : ($ok ? 'ran' : 'failed')][] = $name;
            } catch (Throwable $e) {
                report($e);
                $result['failed'][] = $name;
            }
        }

        return $result;
    }

    /**
     * @return bool|null true = success, false = failed, null = skipped (overlap)
     */
    protected function runEvent(Event $event): ?bool
    {
        if ($event instanceof CallbackEvent) {
            $this->recorder->start($event);

            try {
                $event->run($this->app);
                $ok = $event->exitCode === null || $event->exitCode === 0;
                $this->recorder->finish($event, $ok);

                return $ok;
            } catch (Throwable $e) {
                $this->recorder->finish($event, false, $e->getMessage());

                throw $e;
            }
        }

        $command = self::artisanCommand($event);

        if ($command === null) {
            // A raw shell command (Schedule::exec) cannot run in-process.
            return null;
        }

        if ($event->shouldSkipDueToOverlapping()) {
            return null;
        }

        $this->recorder->start($event);
        $exit = 1;

        try {
            $event->callBeforeCallbacks($this->app);
            $exit = Artisan::call($command);
            $this->recorder->finish($event, $exit === 0, $exit === 0 ? null : trim(Artisan::output()));
        } catch (Throwable $e) {
            $this->recorder->finish($event, false, $e->getMessage());
            $event->finish($this->app, 1);

            throw $e;
        }

        $event->finish($this->app, $exit); // after-callbacks + mutex release

        return $exit === 0;
    }

    /**
     * Extract "name --options" from the shell line Laravel builds ("'/usr/bin/php' 'artisan' name --options").
     */
    public static function artisanCommand(Event $event): ?string
    {
        $command = (string) $event->command;

        if (preg_match('/(?:^|[\s\'"\/])artisan[\'"]?\s+(.+)$/s', $command, $m)) {
            return trim($m[1]);
        }

        return null;
    }
}
