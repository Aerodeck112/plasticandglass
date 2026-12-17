<?php

namespace App\Services\Ai\Usage;

use App\Models\AiUsageLog;
use App\Models\User;
use App\Services\Ai\AiFeature;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Aggregations of `ai_usage_logs` for the usage / cost dashboard.
 */
class UsageReport
{
    /**
     * @return array{calls: int, tokens_in: int, tokens_out: int, cost: float, errors: int, blocked: int}
     */
    public function totals(Carbon $from, Carbon $to): array
    {
        $rows = AiUsageLog::query()->whereBetween('created_at', [$from, $to])->get(['tokens_in', 'tokens_out', 'cost_estimate', 'status']);

        return [
            'calls' => $rows->whereNotIn('status', ['blocked'])->count(),
            'tokens_in' => (int) $rows->sum('tokens_in'),
            'tokens_out' => (int) $rows->sum('tokens_out'),
            'cost' => round((float) $rows->sum(fn (AiUsageLog $row) => (float) $row->cost_estimate), 4),
            'errors' => $rows->where('status', 'error')->count(),
            'blocked' => $rows->where('status', 'blocked')->count(),
        ];
    }

    /**
     * @return Collection<int, array{label: string, calls: int, tokens_in: int, tokens_out: int, cost: float}>
     */
    public function byDay(Carbon $from, Carbon $to): Collection
    {
        return $this->group($from, $to, fn (AiUsageLog $row): string => $row->created_at->timezone('Europe/Bucharest')->format('Y-m-d'))
            ->sortKeysDesc()
            ->map(fn (array $row, string $day): array => ['label' => Carbon::parse($day)->format('d.m.Y')] + $row)
            ->values();
    }

    /**
     * @return Collection<int, array{label: string, calls: int, tokens_in: int, tokens_out: int, cost: float}>
     */
    public function byFeature(Carbon $from, Carbon $to): Collection
    {
        return $this->group($from, $to, fn (AiUsageLog $row): string => (string) $row->feature)
            ->map(fn (array $row, string $feature): array => ['label' => AiFeature::label($feature)] + $row)
            ->sortByDesc('cost')
            ->values();
    }

    /**
     * @return Collection<int, array{label: string, calls: int, tokens_in: int, tokens_out: int, cost: float}>
     */
    public function byUser(Carbon $from, Carbon $to): Collection
    {
        $grouped = $this->group($from, $to, fn (AiUsageLog $row): string => (string) ($row->user_id ?? 0));
        $names = User::query()->whereIn('id', $grouped->keys()->filter()->all())->pluck('name', 'id');

        return $grouped
            ->map(fn (array $row, string $id): array => ['label' => $id === '0' ? 'Vizitatori site / sistem' : (string) ($names[(int) $id] ?? 'Utilizator #'.$id)] + $row)
            ->sortByDesc('cost')
            ->values();
    }

    /**
     * @return Collection<string, array{calls: int, tokens_in: int, tokens_out: int, cost: float}>
     */
    protected function group(Carbon $from, Carbon $to, callable $key): Collection
    {
        return AiUsageLog::query()
            ->whereBetween('created_at', [$from, $to])
            ->where('status', '!=', 'blocked')
            ->get()
            ->groupBy($key)
            ->map(fn (Collection $rows): array => [
                'calls' => $rows->count(),
                'tokens_in' => (int) $rows->sum('tokens_in'),
                'tokens_out' => (int) $rows->sum('tokens_out'),
                'cost' => round((float) $rows->sum(fn (AiUsageLog $row) => (float) $row->cost_estimate), 4),
            ]);
    }
}
