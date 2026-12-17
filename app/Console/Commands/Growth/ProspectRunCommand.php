<?php

namespace App\Console\Commands\Growth;

use App\Enums\RunStatus;
use App\Enums\RunTrigger;
use App\Jobs\Growth\RunProspectingChunk;
use App\Services\Prospecting\CadenceChecker;
use App\Services\Prospecting\ProspectingPipeline;
use Illuminate\Console\Command;

class ProspectRunCommand extends Command
{
    protected $signature = 'b2b:prospect-run
        {--if-due : Pornește doar dacă prospectarea este activată și ultima rulare reușită este mai veche de ~48 h (folosit de cron)}
        {--sync : Rulează toate etapele în acest proces, fără coadă}';

    protected $description = 'Rulează pipeline-ul de prospectare B2B (descoperire, verificare, deduplicare, scor, ciorne de propuneri). Nu trimite niciun mesaj.';

    public function handle(ProspectingPipeline $pipeline, CadenceChecker $cadence): int
    {
        $ifDue = (bool) $this->option('if-due');

        // A run interrupted by the host (worker killed) is resumed, or closed if it is hopelessly old.
        if ($running = $cadence->runningRun()) {
            if ($cadence->isAbandoned($running)) {
                $pipeline->fail($running, (string) __('growth.runs.log.abandoned'));
                $this->warn((string) __('growth.runs.log.abandoned'));
            } elseif ($cadence->isStale($running) || $this->option('sync')) {
                $this->info((string) __('growth.runs.console.resuming', ['id' => $running->id]));

                return $this->process($pipeline, $running->id);
            } else {
                $this->info((string) __('growth.runs.console.already_running', ['id' => $running->id]));

                return self::SUCCESS;
            }
        }

        if ($ifDue && ! $cadence->isDue()) {
            $this->info((string) __('growth.runs.console.not_due'));

            return self::SUCCESS;
        }

        $run = $pipeline->start($ifDue ? RunTrigger::Cron : RunTrigger::Manual);

        if ($run === null) {
            $this->warn((string) __('growth.runs.console.already_running', ['id' => '?']));

            return self::SUCCESS;
        }

        $this->info((string) __('growth.runs.console.started', ['id' => $run->id]));

        return $this->process($pipeline, $run->id);
    }

    protected function process(ProspectingPipeline $pipeline, int $runId): int
    {
        if (! $this->option('sync')) {
            RunProspectingChunk::dispatch($runId);

            return self::SUCCESS;
        }

        $run = \App\Models\ProspectingRun::query()->findOrFail($runId);

        for ($i = 0; $i < 500 && ! $pipeline->advance($run); $i++) {
            // next chunk
        }

        $run->refresh();
        $this->line((string) $run->log);

        return $run->status === RunStatus::Failed ? self::FAILURE : self::SUCCESS;
    }
}
