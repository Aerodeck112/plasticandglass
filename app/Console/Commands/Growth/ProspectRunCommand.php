<?php

namespace App\Console\Commands\Growth;

use App\Enums\RunStatus;
use App\Enums\RunTrigger;
use App\Jobs\Growth\RunProspectingChunk;
use App\Services\Prospecting\CadenceChecker;
use App\Services\Prospecting\ProspectingPipeline;
use App\Services\Crm\Console\RecordsCronRun;
use Illuminate\Console\Command;
use RuntimeException;

class ProspectRunCommand extends Command
{
    use RecordsCronRun;

    protected $signature = 'b2b:prospect-run
        {--if-due : Pornește doar dacă prospectarea este activată și ultima rulare reușită este mai veche de ~48 h (folosit de cron)}
        {--sync : Rulează toate etapele în acest proces, fără coadă}';

    protected $description = 'Rulează pipeline-ul de prospectare B2B (descoperire, verificare, deduplicare, scor, ciorne de propuneri). Nu trimite niciun mesaj.';

    /** @var array<int, string> */
    protected array $lines = [];

    /**
     * Recorded in `cron_runs` like the CRM / System commands (Sistem → Stare sistem shows whether cron is alive).
     */
    public function handle(ProspectingPipeline $pipeline, CadenceChecker $cadence): int
    {
        $this->lines = [];

        return $this->recorded(function () use ($pipeline, $cadence): string {
            $code = $this->runPipeline($pipeline, $cadence);
            $output = implode("\n", $this->lines);

            if ($code !== self::SUCCESS) {
                throw new RuntimeException($output !== '' ? $output : 'b2b:prospect-run failed');
            }

            return $output;
        });
    }

    protected function runPipeline(ProspectingPipeline $pipeline, CadenceChecker $cadence): int
    {
        $ifDue = (bool) $this->option('if-due');

        // A run interrupted by the host (worker killed) is resumed, or closed if it is hopelessly old.
        if ($running = $cadence->runningRun()) {
            if ($cadence->isAbandoned($running)) {
                $pipeline->fail($running, (string) __('growth.runs.log.abandoned'));
                $this->lines[] = ((string) __('growth.runs.log.abandoned'));
            } elseif ($cadence->isStale($running) || $this->option('sync')) {
                $this->lines[] = ((string) __('growth.runs.console.resuming', ['id' => $running->id]));

                return $this->process($pipeline, $running->id);
            } else {
                $this->lines[] = ((string) __('growth.runs.console.already_running', ['id' => $running->id]));

                return self::SUCCESS;
            }
        }

        if ($ifDue && ! $cadence->isDue()) {
            $this->lines[] = ((string) __('growth.runs.console.not_due'));

            return self::SUCCESS;
        }

        $run = $pipeline->start($ifDue ? RunTrigger::Cron : RunTrigger::Manual);

        if ($run === null) {
            $this->lines[] = ((string) __('growth.runs.console.already_running', ['id' => '?']));

            return self::SUCCESS;
        }

        $this->lines[] = ((string) __('growth.runs.console.started', ['id' => $run->id]));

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
        $this->lines[] = ((string) $run->log);

        return $run->status === RunStatus::Failed ? self::FAILURE : self::SUCCESS;
    }
}
