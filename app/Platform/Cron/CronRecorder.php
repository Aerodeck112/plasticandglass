<?php

namespace App\Platform\Cron;

use App\Enums\CronRunStatus;
use App\Models\CronRun;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

/**
 * Writes scheduler activity into `cron_runs`:
 *  - one `schedule:heartbeat` row per scheduler tick (proof that cron works);
 *  - one row per scheduled task run (status, duration, exit code / error).
 * Never lets a logging problem break the scheduler.
 */
class CronRecorder
{
    public const HEARTBEAT = 'schedule:heartbeat';

    /** @var array<string, array{id: int, started: float}> */
    protected array $running = [];

    public function heartbeat(string $via = 'cli'): void
    {
        $this->safely(function () use ($via): void {
            CronRun::query()->create([
                'command' => self::HEARTBEAT,
                'status' => CronRunStatus::Success,
                'started_at' => now(),
                'finished_at' => now(),
                'duration_ms' => 0,
                'output' => $via,
            ]);
        });
    }

    public function lastHeartbeat(): ?Carbon
    {
        try {
            $value = CronRun::query()->where('command', self::HEARTBEAT)->max('started_at');

            return $value ? Carbon::parse($value) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Cron is considered alive when a heartbeat was seen in the last $minutes minutes.
     */
    public function isAlive(int $minutes = 10): bool
    {
        $last = $this->lastHeartbeat();

        return $last !== null && $last->greaterThan(now()->subMinutes($minutes));
    }

    public function starting(ScheduledTaskStarting $event): void
    {
        $this->start($event->task);
    }

    public function finished(ScheduledTaskFinished $event): void
    {
        $exit = $event->task->exitCode;
        $this->finish($event->task, $exit === null || $exit === 0, $exit !== null && $exit !== 0 ? 'Cod de ieșire: '.$exit : null);
    }

    public function failed(ScheduledTaskFailed $event): void
    {
        $this->finish($event->task, false, $event->exception->getMessage());
    }

    public function start(Event $task): void
    {
        $name = self::describe($task);

        if ($name === self::HEARTBEAT) {
            return;
        }

        $this->safely(function () use ($task, $name): void {
            $run = CronRun::query()->create(['command' => $name, 'status' => CronRunStatus::Running, 'started_at' => now()]);
            $this->running[spl_object_hash($task)] = ['id' => (int) $run->getKey(), 'started' => microtime(true)];
        });
    }

    public function finish(Event $task, bool $success, ?string $output = null): void
    {
        $key = spl_object_hash($task);

        if (! isset($this->running[$key])) {
            return;
        }

        $entry = $this->running[$key];
        unset($this->running[$key]);

        $this->safely(function () use ($entry, $success, $output): void {
            CronRun::query()->whereKey($entry['id'])->update([
                'status' => ($success ? CronRunStatus::Success : CronRunStatus::Failed)->value,
                'finished_at' => now(),
                'duration_ms' => (int) round((microtime(true) - $entry['started']) * 1000),
                'output' => $output !== null ? Str::limit($output, 2000) : null,
            ]);
        });
    }

    /**
     * Delete old rows (heartbeats quickly, task runs after the retention period) and close
     * rows left "running" by a killed process.
     */
    public function prune(): int
    {
        $deleted = 0;

        $this->safely(function () use (&$deleted): void {
            $deleted += CronRun::query()->where('command', self::HEARTBEAT)
                ->where('started_at', '<', now()->subHours((int) config('platform.cron.heartbeat_retention_hours', 48)))->delete();
            $deleted += CronRun::query()->where('command', '!=', self::HEARTBEAT)
                ->where('started_at', '<', now()->subDays((int) config('platform.cron.runs_retention_days', 30)))->delete();

            CronRun::query()->where('status', CronRunStatus::Running->value)->where('started_at', '<', now()->subHours(6))
                ->update(['status' => CronRunStatus::Failed->value, 'finished_at' => now(), 'output' => 'Întrerupt (procesul nu a raportat finalizarea).']);
        });

        return $deleted;
    }

    /**
     * Human readable task name: the artisan command without the PHP binary, or the closure description.
     */
    public static function describe(Event $task): string
    {
        if ($task instanceof CallbackEvent) {
            return Str::limit($task->description ?: 'closure', 250, '');
        }

        $artisan = InProcessScheduler::artisanCommand($task);

        return Str::limit($artisan ?? ($task->description ?: (string) $task->command), 250, '');
    }

    protected function safely(callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable) {
            // cron_runs unavailable (not migrated yet, DB down): never break the scheduler.
        }
    }
}
