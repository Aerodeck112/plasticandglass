<?php

namespace App\Services\Prospecting;

/**
 * Typed access to the `b2b.*` runtime settings with safe defaults (shared-hosting friendly limits).
 */
class ProspectingSettings
{
    /** Counties bordering Mureș (default "nearby" list; editable by the admin). */
    public const DEFAULT_NEARBY_COUNTIES = ['Harghita', 'Bistrița-Năsăud', 'Cluj', 'Alba', 'Sibiu', 'Brașov', 'Suceava'];

    public const DEFAULT_WEIGHTS = [
        'industry' => 25,
        'proximity' => 20,
        'vehicle_evidence' => 20,
        'service_fit' => 15,
        'data_quality' => 10,
        'recurring' => 10,
    ];

    public const DEFAULTS = [
        'prospecting_enabled' => false,
        'target_localities' => ['Târgu Mureș'],
        'target_counties' => ['Mureș'],
        'nearby_counties' => self::DEFAULT_NEARBY_COUNTIES,
        'target_industries' => IndustryCatalog::DEFAULT_TARGETS,
        'score_weights' => self::DEFAULT_WEIGHTS,
        'run_interval_hours' => 48,
        'max_new_prospects_per_run' => 25,
        'max_http_requests_per_run' => 60,
        'http_daily_budget' => 300,
        'http_host_delay_ms' => 2000,
        'max_ai_calls_per_run' => 5,
        'max_ai_cost_per_run' => 1.0,
        'ai_cost_per_call_estimate' => 0.02,
        'max_runtime_seconds' => 40,
        'proposals_top_n' => 5,
        'min_score_for_proposal' => 50,
        'daily_prospect_limit' => null,
    ];

    public function get(string $key): mixed
    {
        return settings('b2b.'.$key, self::DEFAULTS[$key] ?? null);
    }

    public function enabled(): bool
    {
        return (bool) $this->get('prospecting_enabled');
    }

    public function int(string $key, int $min = 0, int $max = PHP_INT_MAX): int
    {
        $value = $this->get($key);
        $value = is_numeric($value) ? (int) $value : (int) (self::DEFAULTS[$key] ?? 0);

        return max($min, min($max, $value));
    }

    public function float(string $key): float
    {
        $value = $this->get($key);

        return is_numeric($value) ? max(0.0, (float) $value) : (float) (self::DEFAULTS[$key] ?? 0);
    }

    /**
     * @return array<int, string>
     */
    public function list(string $key): array
    {
        $value = $this->get($key);

        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(array_map(fn ($v) => is_scalar($v) ? trim((string) $v) : '', $value), fn ($v) => $v !== ''));
    }

    /**
     * Scoring weights: unknown keys ignored, missing keys default; values are non-negative integers.
     *
     * @return array<string, int>
     */
    public function weights(): array
    {
        $stored = $this->get('score_weights');
        $stored = is_array($stored) ? $stored : [];
        $weights = [];

        foreach (self::DEFAULT_WEIGHTS as $key => $default) {
            $weights[$key] = isset($stored[$key]) && is_numeric($stored[$key]) ? max(0, (int) $stored[$key]) : $default;
        }

        return $weights;
    }

    /** Hours that must pass since the last successful run (one hour of tolerance for cron jitter). */
    public function minHoursBetweenRuns(): int
    {
        return max(1, $this->int('run_interval_hours', 2) - 1);
    }

    public function botUserAgent(): string
    {
        $site = (string) settings('company.website', config('app.url'));

        return 'PlasticAndGlassBot/1.0 (+'.$site.'; prospectare B2B; respecta robots.txt)';
    }
}
