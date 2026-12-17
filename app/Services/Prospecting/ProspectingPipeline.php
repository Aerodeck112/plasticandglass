<?php

namespace App\Services\Prospecting;

use App\Enums\ProspectStatus;
use App\Enums\RunStatus;
use App\Enums\RunTrigger;
use App\Models\Prospect;
use App\Models\ProspectingRun;
use App\Models\ProspectSource;
use App\Services\Prospecting\Connectors\ConnectorRegistry;
use App\Services\Prospecting\Http\BudgetExceededException;
use App\Services\Prospecting\Http\FetchException;
use App\Services\Prospecting\Http\SafeHttpFetcher;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The B2B prospecting pipeline, written for shared hosting: it advances in short, resumable chunks.
 *
 * Phases: discover (enabled sources) → enrich (verify on the company's own website) → score (classify, score,
 * relevant services) → proposals (drafts for the top N; NEVER sent) → finalize (report + admin notification).
 * De-duplication happens while recording candidates.
 *
 * All progress lives in `prospecting_runs.stats.state` and is saved after every unit of work, so the process
 * can be killed at any moment and the next chunk continues where it stopped. A cache lock prevents overlap.
 */
class ProspectingPipeline
{
    public const LOCK_KEY = 'growth:prospecting-pipeline';

    public const COUNTERS = [
        'sources' => 0, 'candidates' => 0, 'created' => 0, 'duplicates_prospect' => 0, 'duplicates_customer' => 0,
        'invalid' => 0, 'dropped_emails' => 0, 'enriched' => 0, 'enrich_failed' => 0, 'scored' => 0,
        'proposals_ai' => 0, 'proposals_template' => 0, 'http_requests' => 0, 'ai_calls' => 0, 'chunks' => 0,
    ];

    /** @var (callable(): float)|null test hook for the clock */
    protected $clock = null;

    public function __construct(
        protected ProspectingSettings $settings,
        protected ConnectorRegistry $connectors,
        protected ProspectRecorder $recorder,
        protected WebsiteEnricher $enricher,
        protected ProspectScorer $scorer,
        protected ProposalGenerator $proposals,
        protected SafeHttpFetcher $fetcher,
        protected RunNotifier $notifier,
        protected CadenceChecker $cadence,
    ) {}

    public function useClock(?callable $clock): static
    {
        $this->clock = $clock;

        return $this;
    }

    /**
     * Create a run. Returns null when another run is still in progress.
     */
    public function start(RunTrigger $trigger): ?ProspectingRun
    {
        if ($this->cadence->runningRun() !== null) {
            return null;
        }

        $sourceIds = ProspectSource::query()->enabled()->orderBy('id')->pluck('id')->all();

        $run = ProspectingRun::query()->create([
            'trigger' => $trigger,
            'status' => RunStatus::Running,
            'started_at' => now(),
            'cost_estimate' => 0,
            'stats' => self::COUNTERS + [
                'limits_hit' => [],
                'state' => [
                    'phase' => 'discover',
                    'source_ids' => $sourceIds,
                    'source_index' => 0,
                    'cursor' => null,
                    'pending_enrich' => [],
                    'pending_score' => [],
                    'proposal_ids' => null,
                ],
            ],
            'log' => '',
        ]);

        $this->log($run, __('growth.runs.log.started', ['trigger' => $trigger->label(), 'sources' => count($sourceIds)]));
        $run->save();

        return $run;
    }

    /**
     * Process one chunk (bounded by `b2b.max_runtime_seconds`). Returns true when the run has finished
     * (completed or failed), false when another chunk is needed.
     */
    public function advance(ProspectingRun $run): bool
    {
        $lock = Cache::lock(self::LOCK_KEY, max(120, $this->settings->int('max_runtime_seconds', 5, 600) * 3));

        if (! $lock->get()) {
            return false; // another worker is on it
        }

        try {
            $run->refresh();

            if ($run->status !== RunStatus::Running) {
                return true;
            }

            return $this->runChunk($run);
        } catch (Throwable $e) {
            report($e);
            $this->fail($run, $e->getMessage());

            return true;
        } finally {
            $lock->release();
        }
    }

    public function fail(ProspectingRun $run, string $error): void
    {
        $this->log($run, __('growth.runs.log.failed', ['error' => $error]));
        $run->forceFill(['status' => RunStatus::Failed, 'finished_at' => now(), 'error' => mb_substr($error, 0, 2000)])->save();
    }

    protected function runChunk(ProspectingRun $run): bool
    {
        $deadline = $this->time() + $this->settings->int('max_runtime_seconds', 5, 600);
        $stats = $run->stats ?? [];
        $stats['chunks'] = ($stats['chunks'] ?? 0) + 1;

        $httpLimit = $this->settings->int('max_http_requests_per_run');
        $this->fetcher->setRunBudget(max(0, $httpLimit - (int) ($stats['http_requests'] ?? 0)));
        $httpBefore = 0;

        $save = function () use ($run, &$stats, &$httpBefore): void {
            $made = $this->fetcher->requestsMade();
            $stats['http_requests'] = ($stats['http_requests'] ?? 0) + ($made - $httpBefore);
            $httpBefore = $made;
            $run->stats = $stats;
            $run->save();
        };

        while ($this->time() < $deadline) {
            $phase = $stats['state']['phase'] ?? 'done';

            $continue = match ($phase) {
                'discover' => $this->discoverStep($run, $stats),
                'enrich' => $this->enrichStep($run, $stats),
                'score' => $this->scoreStep($run, $stats),
                'proposals' => $this->proposalStep($run, $stats),
                'finalize' => $this->finalize($run, $stats),
                default => false,
            };

            $save();

            if (! $continue) {
                return true;
            }
        }

        $this->log($run, __('growth.runs.log.chunk_paused', ['phase' => $stats['state']['phase']]));
        $save();

        return false;
    }

    /**
     * @param  array<string, mixed>  $stats
     */
    protected function discoverStep(ProspectingRun $run, array &$stats): bool
    {
        $state = &$stats['state'];
        $sourceId = $state['source_ids'][$state['source_index']] ?? null;
        $remaining = $this->remainingNewProspects($stats);

        if ($sourceId === null || $remaining <= 0) {
            if ($sourceId !== null) {
                $this->limitHit($run, $stats, 'max_new_prospects');
            }

            return $this->enterEnrich($run, $stats);
        }

        $source = ProspectSource::query()->enabled()->find($sourceId);
        $nextSource = function () use (&$state, $source): void {
            $state['source_index']++;
            $state['cursor'] = null;
            $source?->forceFill(['last_run_at' => now()])->save();
        };

        if ($source === null || ! $this->connectors->has($source->type)) {
            $nextSource();

            return true;
        }

        if ($state['cursor'] === null) {
            $stats['sources']++;
        }

        try {
            $batch = $this->connectors->for($source->type)->discover($source, $state['cursor'], min(50, $remaining * 3));
        } catch (BudgetExceededException $e) {
            $this->limitHit($run, $stats, 'http_requests', $e->getMessage());

            return $this->enterEnrich($run, $stats);
        } catch (FetchException $e) {
            $this->log($run, __('growth.runs.log.source_error', ['source' => $source->name, 'error' => $e->getMessage()]));
            $nextSource();

            return true;
        }

        foreach ($batch->messages as $message) {
            $this->log($run, $source->name.': '.$message);
        }

        foreach ($batch->candidates as $candidate) {
            if ($this->remainingNewProspects($stats) <= 0) {
                $this->limitHit($run, $stats, 'max_new_prospects');

                break;
            }

            $stats['candidates']++;
            $result = $this->recorder->record($candidate);
            $stats['dropped_emails'] += $result['dropped_email'] ? 1 : 0;

            if ($result['prospect']) {
                $stats['created']++;
                $state['pending_enrich'][] = $result['prospect']->id;
                $state['pending_score'][] = $result['prospect']->id;
            } elseif ($result['duplicate']) {
                $stats['duplicates_'.$result['duplicate']['type']]++;
            } else {
                $stats['invalid']++;
            }
        }

        $this->log($run, __('growth.runs.log.source_batch', ['source' => $source->name, 'count' => count($batch->candidates), 'created' => $stats['created']]));

        if ($batch->nextCursor === null) {
            $nextSource();
        } else {
            $state['cursor'] = $batch->nextCursor;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $stats
     */
    protected function enterEnrich(ProspectingRun $run, array &$stats): bool
    {
        $state = &$stats['state'];

        // Backlog: prospects added by hand / CSV that were never processed.
        $backlog = Prospect::query()
            ->where('status', ProspectStatus::New->value)
            ->whereNull('score_breakdown')
            ->whereNotIn('id', $state['pending_score'] ?: [0])
            ->orderBy('id')
            ->limit(max(1, $this->settings->int('max_new_prospects_per_run')) * 2)
            ->pluck('id')
            ->all();

        $state['pending_enrich'] = array_values(array_unique(array_merge($state['pending_enrich'], $backlog)));
        $state['pending_score'] = array_values(array_unique(array_merge($state['pending_score'], $backlog)));
        $state['phase'] = 'enrich';

        $this->log($run, __('growth.runs.log.enrich_start', ['count' => count($state['pending_enrich'])]));

        return true;
    }

    /**
     * @param  array<string, mixed>  $stats
     */
    protected function enrichStep(ProspectingRun $run, array &$stats): bool
    {
        $state = &$stats['state'];

        if ($state['pending_enrich'] === []) {
            $state['phase'] = 'score';

            return true;
        }

        $prospect = Prospect::query()->find($state['pending_enrich'][0]);

        if ($prospect !== null && filled($prospect->website)) {
            try {
                $result = $this->enricher->enrich($prospect);
                $stats[$result['ok'] ? 'enriched' : 'enrich_failed']++;

                if (! $result['ok']) {
                    $this->log($run, $prospect->company_name.': '.$result['message']);
                }
            } catch (BudgetExceededException $e) {
                $this->limitHit($run, $stats, 'http_requests', $e->getMessage());
                $state['pending_enrich'] = [];
                $state['phase'] = 'score';

                return true;
            }
        }

        array_shift($state['pending_enrich']);

        return true;
    }

    /**
     * @param  array<string, mixed>  $stats
     */
    protected function scoreStep(ProspectingRun $run, array &$stats): bool
    {
        $state = &$stats['state'];

        if ($state['pending_score'] === []) {
            $state['phase'] = 'proposals';
            $this->log($run, __('growth.runs.log.scored', ['count' => $stats['scored']]));

            return true;
        }

        foreach (array_splice($state['pending_score'], 0, 10) as $id) {
            if ($prospect = Prospect::query()->find($id)) {
                $this->scorer->apply($prospect);
                $stats['scored']++;
                $state['scored_ids'][] = $prospect->id;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $stats
     */
    protected function proposalStep(ProspectingRun $run, array &$stats): bool
    {
        $state = &$stats['state'];

        if ($state['proposal_ids'] === null) {
            $state['proposal_ids'] = Prospect::query()
                ->whereIn('id', $state['scored_ids'] ?? [0])
                ->where('status', ProspectStatus::New->value)
                ->where('score', '>=', $this->settings->int('min_score_for_proposal', 0, 100))
                ->whereNull('proposal_draft')
                ->orderByDesc('score')
                ->orderBy('id')
                ->limit($this->settings->int('proposals_top_n', 0, 100))
                ->pluck('id')
                ->all();
        }

        if ($state['proposal_ids'] === []) {
            $state['phase'] = 'finalize';

            return true;
        }

        $prospect = Prospect::query()->find(array_shift($state['proposal_ids']));

        if ($prospect === null) {
            return true;
        }

        $cost = (float) $run->cost_estimate;
        $perCall = $this->settings->float('ai_cost_per_call_estimate');
        $allowAi = $stats['ai_calls'] < $this->settings->int('max_ai_calls_per_run')
            && ($cost + $perCall) <= $this->settings->float('max_ai_cost_per_run');

        if (! $allowAi && $this->proposals->aiConfigured()) {
            $this->limitHit($run, $stats, 'ai_budget');
        }

        $result = $this->proposals->generate($prospect, $allowAi);

        if ($result['ai_attempted']) {
            $stats['ai_calls']++;
            $run->cost_estimate = round($cost + ($result['cost'] > 0 ? $result['cost'] : $perCall), 4);
        }

        $stats['proposals_'.$result['via']]++;

        if ($result['error']) {
            $this->log($run, __('growth.runs.log.ai_fallback', ['company' => $prospect->company_name, 'error' => $result['error']]));
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $stats
     */
    protected function finalize(ProspectingRun $run, array &$stats): bool
    {
        $ids = $stats['state']['scored_ids'] ?? [];

        $stats['report'] = [
            'top' => Prospect::query()->whereIn('id', $ids ?: [0])->orderByDesc('score')->orderBy('id')->limit(10)
                ->get(['id', 'company_name', 'score', 'locality', 'industry_category', 'contact_eligibility'])
                ->map(fn (Prospect $p) => [
                    'id' => $p->id,
                    'company_name' => $p->company_name,
                    'score' => $p->score,
                    'locality' => $p->locality,
                    'industry' => $p->industry_category,
                    'eligibility' => $p->contact_eligibility->value,
                ])->all(),
        ];
        $stats['state'] = ['phase' => 'done'];

        $this->log($run, __('growth.runs.log.finished', [
            'created' => $stats['created'],
            'duplicates' => $stats['duplicates_prospect'] + $stats['duplicates_customer'],
            'scored' => $stats['scored'],
            'proposals' => $stats['proposals_ai'] + $stats['proposals_template'],
        ]));

        $run->stats = $stats;
        $run->forceFill(['status' => RunStatus::Completed, 'finished_at' => now()])->save();

        try {
            $this->notifier->notify($run);
        } catch (Throwable $e) {
            report($e);
            $this->log($run, __('growth.runs.log.notify_failed', ['error' => $e->getMessage()]));
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $stats
     */
    protected function remainingNewProspects(array $stats): int
    {
        $remaining = $this->settings->int('max_new_prospects_per_run') - (int) $stats['created'];
        $daily = $this->settings->get('daily_prospect_limit');

        if (is_numeric($daily) && (int) $daily > 0) {
            $today = Prospect::query()->where('created_at', '>=', now()->startOfDay())->count();
            $remaining = min($remaining, (int) $daily - $today);
        }

        return max(0, $remaining);
    }

    /**
     * @param  array<string, mixed>  $stats
     */
    protected function limitHit(ProspectingRun $run, array &$stats, string $limit, ?string $detail = null): void
    {
        if (in_array($limit, $stats['limits_hit'] ?? [], true)) {
            return;
        }

        $stats['limits_hit'][] = $limit;
        $this->log($run, __('growth.runs.limits.'.$limit).($detail ? ' ('.$detail.')' : ''));
    }

    protected function log(ProspectingRun $run, string $line): void
    {
        $log = (string) $run->log.'['.now()->format('d.m.Y H:i:s').'] '.$line."\n";
        $run->log = strlen($log) > 200_000 ? substr($log, -200_000) : $log;
    }

    protected function time(): float
    {
        return $this->clock ? (float) ($this->clock)() : microtime(true);
    }
}
