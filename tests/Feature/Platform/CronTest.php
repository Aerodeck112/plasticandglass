<?php

namespace Tests\Feature\Platform;

use App\Models\CronRun;
use App\Platform\Cron\CronRecorder;
use App\Platform\Cron\WebCron;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;

use App\Enums\CronRunStatus;
use App\Platform\Cron\InProcessScheduler;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

class CronTest extends PlatformTestCase
{
    use RefreshDatabase;

    public function test_heartbeat_is_recorded_and_pruned(): void
    {
        $recorder = app(CronRecorder::class);
        $this->assertFalse($recorder->isAlive());

        $recorder->heartbeat('cli');

        $this->assertTrue($recorder->isAlive());
        $this->assertNotNull($recorder->lastHeartbeat());

        CronRun::query()->update(['started_at' => now()->subDays(90), 'finished_at' => now()->subDays(90)]);
        $this->assertGreaterThanOrEqual(1, $recorder->prune());
        $this->assertSame(0, CronRun::query()->count());
    }

    public function test_web_cron_requires_the_secret_and_only_its_hash_is_stored(): void
    {
        $secret = str_repeat('a1B2', 12);
        app(WebCron::class)->storeSecret($secret);

        $stored = (string) app(Settings::class)->get('security.web_cron_secret_hash');
        $this->assertSame(hash('sha256', $secret), $stored);
        $this->assertTrue(app(WebCron::class)->verify($secret));
        $this->assertFalse(app(WebCron::class)->verify(str_repeat('b', 48)));

        $this->get('/cron/'.str_repeat('b', 48))->assertNotFound();
        $this->get('/cron/short')->assertNotFound();
        $this->assertSame(0, CronRun::query()->count());
    }

    public function test_web_cron_is_disabled_until_a_secret_is_configured(): void
    {
        $this->assertFalse(app(WebCron::class)->isConfigured());
        $this->get('/cron/'.str_repeat('a', 48))->assertNotFound();
    }

    public function test_platform_schedule_registers_queue_drain_heartbeat_and_backup_tick(): void
    {
        $this->artisan('schedule:list')->assertSuccessful()
            ->expectsOutputToContain('queue:work')
            ->expectsOutputToContain('platform:backup:tick')
            ->expectsOutputToContain('platform:cron:prune');
    }

    public function test_in_process_scheduler_records_each_self_recording_command_exactly_once(): void
    {
        Queue::fake();
        Mail::fake();
        $this->travelTo(now()->setTime(0, 15)); // crm:expire-quotes (00:15) + every-minute and every-5-minutes tasks are due

        $result = app(InProcessScheduler::class)->run(skipPrefixes: ['queue:work', 'platform:backup:tick']);

        $this->assertSame([], $result['failed']);

        foreach (['crm:expire-quotes', 'crm:send-appointment-reminders', 'email:campaigns-dispatch'] as $command) {
            $this->assertContains($command, $result['ran']);
            $runs = CronRun::query()->where('command', 'like', $command.'%')->get();
            $this->assertCount(1, $runs, $command.' is recorded once per scheduler run');
            $this->assertSame(CronRunStatus::Success, $runs[0]->status);
            $this->assertNotNull($runs[0]->finished_at);
            $this->assertNotSame('', trim((string) $runs[0]->output), $command.' keeps its own summary on the scheduler row');
        }

        $this->assertSame(1, CronRun::query()->where('command', CronRecorder::HEARTBEAT)->count());
        $this->assertFalse(getenv(CronRecorder::RUN_ENV), 'the run id does not leak past the task');
    }

    public function test_schedule_run_child_processes_reuse_the_scheduler_row_and_manual_runs_create_their_own(): void
    {
        $recorder = app(CronRecorder::class);
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'gdpr:purge-exports'));
        $this->assertNotNull($event);

        // What schedule:run does: ScheduledTaskStarting → child process (inherits the environment) → ScheduledTaskFinished.
        $recorder->starting(new ScheduledTaskStarting($event));
        $this->assertSame((string) CronRun::query()->value('id'), getenv(CronRecorder::RUN_ENV));
        $this->artisan('gdpr:purge-exports')->assertSuccessful();
        // A different command started meanwhile (e.g. from a queued job) must not take over the row.
        $this->artisan('crm:expire-quotes')->assertSuccessful();
        $event->exitCode = 0;
        $recorder->finished(new ScheduledTaskFinished($event, 0.1));

        $this->assertSame(1, CronRun::query()->where('command', 'gdpr:purge-exports')->count());
        $run = CronRun::query()->where('command', 'gdpr:purge-exports')->first();
        $this->assertSame(CronRunStatus::Success, $run->status);
        $this->assertNotSame('', trim((string) $run->output));
        $this->assertSame(1, CronRun::query()->where('command', 'crm:expire-quotes')->count());
        $this->assertFalse(getenv(CronRecorder::RUN_ENV));

        // Manual run: no scheduler row exists, the command records itself.
        $this->artisan('gdpr:purge-exports')->assertSuccessful();
        $this->assertSame(2, CronRun::query()->where('command', 'gdpr:purge-exports')->count());

        // A failing exit code wins over what the command wrote.
        $recorder->starting(new ScheduledTaskStarting($event));
        $event->exitCode = 1;
        $recorder->finished(new ScheduledTaskFinished($event, 0.1));
        $this->assertSame(CronRunStatus::Failed, CronRun::query()->latest('id')->first()->status);
    }

    public function test_every_minute_tasks_do_not_flood_cron_runs(): void
    {
        $recorder = app(CronRecorder::class);
        $frequent = $recorder->everyMinuteCommands();

        $this->assertContains('email:campaigns-dispatch', $frequent);
        $this->assertContains('platform:backup:tick', $frequent);
        $this->assertNotContains('crm:expire-quotes', $frequent);
        $this->assertNotContains(CronRecorder::HEARTBEAT, $frequent);

        $row = fn (string $command, string $status, int $hoursAgo) => CronRun::query()->create([
            'command' => $command, 'status' => $status, 'started_at' => now()->subHours($hoursAgo), 'finished_at' => now()->subHours($hoursAgo),
        ])->id;

        $oldOk = $row('email:campaigns-dispatch', 'success', 72);
        $recentOk = $row('email:campaigns-dispatch', 'success', 2);
        $oldFailed = $row('email:campaigns-dispatch', 'failed', 72);
        $dailyOk = $row('crm:expire-quotes', 'success', 72);

        $this->assertSame(1, $recorder->prune());

        $this->assertDatabaseMissing('cron_runs', ['id' => $oldOk]);
        foreach ([$recentOk, $oldFailed, $dailyOk] as $id) {
            $this->assertDatabaseHas('cron_runs', ['id' => $id]);
        }
    }
}
