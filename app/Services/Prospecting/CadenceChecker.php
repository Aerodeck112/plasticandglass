<?php

namespace App\Services\Prospecting;

use App\Enums\RunStatus;
use App\Models\ProspectingRun;
use Carbon\CarbonInterface;

/**
 * "Every 48 hours" implemented as a last-run check (a cron expression such as `0 3 *\/2 * *` drifts at month ends):
 * the scheduler asks hourly during the night and a run starts only when the previous SUCCESSFUL automatic run
 * finished at least (interval − 1) hours ago, i.e. ≥ 47 h for the default 48 h interval.
 */
class CadenceChecker
{
    public const STALE_MINUTES = 15;

    public const ABANDON_HOURS = 6;

    public function __construct(protected ProspectingSettings $settings) {}

    public function isDue(?CarbonInterface $now = null): bool
    {
        $now ??= now();

        if (! $this->settings->enabled() || $this->runningRun() !== null) {
            return false;
        }

        $last = $this->lastSuccessfulRunAt();

        return $last === null || $last->diffInMinutes($now, false) >= $this->settings->minHoursBetweenRuns() * 60;
    }

    public function lastSuccessfulRunAt(): ?CarbonInterface
    {
        return ProspectingRun::query()
            ->where('status', RunStatus::Completed->value)
            ->whereNotNull('finished_at')
            ->orderByDesc('finished_at')
            ->first()?->finished_at;
    }

    public function nextDueAt(): ?CarbonInterface
    {
        $last = $this->lastSuccessfulRunAt();

        return $last?->copy()->addHours($this->settings->minHoursBetweenRuns());
    }

    public function runningRun(): ?ProspectingRun
    {
        return ProspectingRun::query()->where('status', RunStatus::Running->value)->orderByDesc('id')->first();
    }

    /** A running run nobody has touched for a while (worker killed by the host) – must be resumed. */
    public function isStale(ProspectingRun $run, ?CarbonInterface $now = null): bool
    {
        return $run->status === RunStatus::Running && $run->updated_at !== null
            && $run->updated_at->diffInMinutes($now ?? now(), false) >= self::STALE_MINUTES;
    }

    public function isAbandoned(ProspectingRun $run, ?CarbonInterface $now = null): bool
    {
        return $run->status === RunStatus::Running && $run->started_at !== null
            && $run->started_at->diffInHours($now ?? now(), false) >= self::ABANDON_HOURS;
    }
}
