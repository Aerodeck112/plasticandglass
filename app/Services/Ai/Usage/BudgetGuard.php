<?php

namespace App\Services\Ai\Usage;

use App\Models\AiUsageLog;
use App\Services\Ai\AiSettings;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Enforces the daily / monthly token and cost budgets (global, per feature, per admin user).
 *
 * Fails closed: when a limit is reached – or usage cannot be read – the call is refused before any provider request.
 */
class BudgetGuard
{
    public function __construct(protected AiSettings $settings) {}

    /**
     * Returns null when the call may proceed, otherwise the scope that blocked it
     * ("global" | "feature" | "user" | "unavailable").
     */
    public function blockedBy(string $feature, ?int $userId = null): ?string
    {
        try {
            foreach ($this->status($feature, $userId) as $scope => $rows) {
                foreach ($rows as $row) {
                    if ($row['limit'] !== null && $row['used'] >= $row['limit']) {
                        return $scope;
                    }
                }
            }
        } catch (Throwable $e) {
            report($e);

            return 'unavailable';
        }

        return null;
    }

    /**
     * Usage vs. limit for every configured scope (also used by the dashboard for the budget bars).
     *
     * @return array<string, array<int, array{key: string, used: float, limit: float|null}>>
     */
    public function status(?string $feature = null, ?int $userId = null): array
    {
        $out = ['global' => $this->rows($this->settings->globalBudget(), null, null)];

        if ($feature !== null) {
            $out['feature'] = $this->rows($this->settings->featureBudget($feature), $feature, null);
        }

        if ($userId !== null) {
            $out['user'] = $this->rows($this->settings->userBudget(), null, $userId);
        }

        return $out;
    }

    /**
     * @param  array<string, float|null>  $budget
     * @return array<int, array{key: string, used: float, limit: float|null}>
     */
    protected function rows(array $budget, ?string $feature, ?int $userId): array
    {
        $rows = [];
        $usage = [];

        foreach ($budget as $key => $limit) {
            if ($limit === null && ($feature !== null || $userId !== null)) {
                continue; // nothing configured for this scope – skip the query
            }

            [$period, $metric] = explode('_', $key, 2);
            $usage[$period] ??= $this->usage($period, $feature, $userId);

            $rows[] = ['key' => $key, 'used' => (float) $usage[$period][$metric], 'limit' => $limit];
        }

        return $rows;
    }

    /**
     * @return array{tokens: int, cost: float}
     */
    public function usage(string $period, ?string $feature = null, ?int $userId = null): array
    {
        $since = $period === 'daily' ? Carbon::now()->startOfDay() : Carbon::now()->startOfMonth();

        $row = AiUsageLog::query()
            ->where('created_at', '>=', $since)
            ->when($feature !== null, fn ($q) => $q->where('feature', $feature))
            ->when($userId !== null, fn ($q) => $q->where('user_id', $userId))
            ->selectRaw('COALESCE(SUM(tokens_in), 0) + COALESCE(SUM(tokens_out), 0) AS tokens, COALESCE(SUM(cost_estimate), 0) AS cost')
            ->toBase()
            ->first();

        return ['tokens' => (int) ($row->tokens ?? 0), 'cost' => (float) ($row->cost ?? 0)];
    }
}
