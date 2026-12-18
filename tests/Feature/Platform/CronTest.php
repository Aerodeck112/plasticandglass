<?php

namespace Tests\Feature\Platform;

use App\Models\CronRun;
use App\Platform\Cron\CronRecorder;
use App\Platform\Cron\WebCron;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;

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
}
