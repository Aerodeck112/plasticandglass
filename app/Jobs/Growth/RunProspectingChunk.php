<?php

namespace App\Jobs\Growth;

use App\Enums\RunStatus;
use App\Models\ProspectingRun;
use App\Services\Prospecting\ProspectingPipeline;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One short chunk of a prospecting run. Re-dispatches itself until the run is finished, so the cron-drained
 * database queue (max ~50 s per worker) can carry a run of any length. Safe to be killed: state is in the run row.
 */
class RunProspectingChunk implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public int $runId, public int $chunk = 1) {}

    public function handle(ProspectingPipeline $pipeline): void
    {
        $run = ProspectingRun::query()->find($this->runId);

        if ($run === null || $run->status !== RunStatus::Running) {
            return;
        }

        $finished = $pipeline->advance($run);

        // Hard stop against runaway loops; the nightly scheduler resumes / abandons stale runs.
        if (! $finished && $this->chunk < 200) {
            static::dispatch($this->runId, $this->chunk + 1);
        }
    }
}
