<?php

namespace Tests\Feature\Growth;

use App\Enums\CronRunStatus;
use App\Models\CronRun;

class CronRunsTest extends GrowthTestCase
{
    public function test_growth_commands_record_their_runs_in_cron_runs(): void
    {
        foreach (['b2b:prospect-run --if-due' => 'b2b:prospect-run', 'email:campaigns-dispatch' => 'email:campaigns-dispatch', 'email:bounces-check' => 'email:bounces-check'] as $call => $name) {
            $this->artisan($call)->assertSuccessful();

            $run = CronRun::query()->where('command', $name)->latest('id')->first();
            $this->assertNotNull($run, $name);
            $this->assertSame(CronRunStatus::Success, $run->status);
            $this->assertNotNull($run->finished_at);
            $this->assertNotSame('', trim((string) $run->output), $name.' stores what it did');
        }

        $this->assertSame(3, CronRun::query()->count());
    }
}
