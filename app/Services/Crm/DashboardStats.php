<?php

namespace App\Services\Crm;

use App\Enums\AppointmentStatus;
use App\Enums\ClaimStatus;
use App\Enums\QuoteStatus;
use App\Enums\WorkOrderStatus;
use App\Models\Appointment;
use App\Models\Claim;
use App\Models\Communication;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadStageChange;
use App\Models\PipelineStage;
use App\Models\Prospect;
use App\Models\Quote;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkOrder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Aggregate (COUNT / SUM … GROUP BY) queries behind the dashboard widgets. Nothing here loads full collections
 * of business records – every figure is computed by the database.
 */
class DashboardStats
{
    public const PERIODS = [
        'today' => 'Azi',
        '7d' => 'Ultimele 7 zile',
        '30d' => 'Ultimele 30 de zile',
        'month' => 'Luna curentă',
        'quarter' => 'Trimestrul curent',
        'year' => 'Anul curent',
    ];

    public const DEFAULT_PERIOD = '30d';

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public static function range(?string $period): array
    {
        $now = CarbonImmutable::now();

        $from = match ($period) {
            'today' => $now->startOfDay(),
            '7d' => $now->subDays(6)->startOfDay(),
            'month' => $now->startOfMonth(),
            'quarter' => $now->startOfQuarter(),
            'year' => $now->startOfYear(),
            default => $now->subDays(29)->startOfDay(),
        };

        return [$from, $now->endOfDay()];
    }

    public static function periodLabel(?string $period): string
    {
        return self::PERIODS[$period ?? ''] ?? self::PERIODS[self::DEFAULT_PERIOD];
    }

    /** @return array<string, int> */
    public function leads(?string $period): array
    {
        [$from, $to] = self::range($period);

        $row = Lead::query()->toBase()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN type = 'quote' THEN 1 ELSE 0 END) as quotes")
            ->whereBetween('created_at', [$from, $to])
            ->first();

        return [
            'new' => (int) ($row->total ?? 0),
            'quote_requests' => (int) ($row->quotes ?? 0),
            // not period-bound: everything still waiting for a first contact
            'uncontacted' => Lead::query()->open()->whereNull('contacted_at')->count(),
        ];
    }

    /** @return array{today: int, week: int} */
    public function appointments(): array
    {
        $now = CarbonImmutable::now();
        $active = [AppointmentStatus::Cancelled->value, AppointmentStatus::NoShow->value];

        $row = Appointment::query()->toBase()
            ->selectRaw('SUM(CASE WHEN starts_at BETWEEN ? AND ? THEN 1 ELSE 0 END) as today', [$now->startOfDay(), $now->endOfDay()])
            ->selectRaw('COUNT(*) as week')
            ->whereNotIn('status', $active)
            ->whereBetween('starts_at', [$now->startOfWeek(), $now->endOfWeek()])
            ->first();

        return ['today' => (int) ($row->today ?? 0), 'week' => (int) ($row->week ?? 0)];
    }

    /** @return array{sent: int, accepted: int, accepted_value: float} */
    public function quotes(?string $period): array
    {
        [$from, $to] = self::range($period);

        return [
            'sent' => Quote::query()->whereBetween('sent_at', [$from, $to])->count(),
            'accepted' => Quote::query()->whereBetween('accepted_at', [$from, $to])->count(),
            'accepted_value' => (float) Quote::query()->whereBetween('accepted_at', [$from, $to])->sum('total'),
        ];
    }

    /** @return array{in_progress: int, finished: int} */
    public function workOrders(?string $period): array
    {
        [$from, $to] = self::range($period);
        $closed = [WorkOrderStatus::Delivered->value, WorkOrderStatus::Cancelled->value];

        return [
            'in_progress' => WorkOrder::query()->whereNotIn('status', $closed)->count(),
            'finished' => WorkOrder::query()->whereIn('status', [WorkOrderStatus::Ready->value, WorkOrderStatus::Delivered->value])
                ->whereBetween('updated_at', [$from, $to])->count(),
        ];
    }

    public function openClaims(): int
    {
        return Claim::query()->whereNotIn('status', [ClaimStatus::Closed->value, ClaimStatus::Rejected->value, ClaimStatus::Completed->value])->count();
    }

    public function activeCustomers(): int
    {
        return Customer::query()->active()->count();
    }

    public function prospects(): int
    {
        return Prospect::query()->count();
    }

    /**
     * Won / (won + lost) for leads closed in the period.
     *
     * @return array{won: int, lost: int, rate: float|null}
     */
    public function conversion(?string $period): array
    {
        [$from, $to] = self::range($period);

        $row = Lead::query()->toBase()
            ->join('pipeline_stages', 'pipeline_stages.id', '=', 'leads.pipeline_stage_id')
            ->whereBetween('leads.closed_at', [$from, $to])
            ->selectRaw('SUM(CASE WHEN pipeline_stages.is_won = 1 THEN 1 ELSE 0 END) as won')
            ->selectRaw('SUM(CASE WHEN pipeline_stages.is_lost = 1 THEN 1 ELSE 0 END) as lost')
            ->first();

        $won = (int) ($row->won ?? 0);
        $lost = (int) ($row->lost ?? 0);

        return ['won' => $won, 'lost' => $lost, 'rate' => ($won + $lost) > 0 ? round($won / ($won + $lost) * 100, 1) : null];
    }

    /** @return array<string, int> source => leads */
    public function sources(?string $period): array
    {
        [$from, $to] = self::range($period);

        return Lead::query()->toBase()
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw("COALESCE(NULLIF(utm_source, ''), NULLIF(source, ''), 'necunoscut') as src, COUNT(*) as total")
            ->groupBy('src')->orderByDesc('total')->limit(10)
            ->pluck('total', 'src')->map(fn ($v): int => (int) $v)->all();
    }

    /**
     * Value of accepted quotes per month, last $months months (database-agnostic: grouped in PHP over one
     * narrow two-column result set).
     *
     * @return array<string, float> 'Y-m' => value
     */
    public function acceptedValueByMonth(int $months = 12): array
    {
        $start = CarbonImmutable::now()->startOfMonth()->subMonths($months - 1);
        $out = [];

        for ($i = 0; $i < $months; $i++) {
            $out[$start->addMonths($i)->format('Y-m')] = 0.0;
        }

        Quote::query()->toBase()
            ->where('accepted_at', '>=', $start)->select(['accepted_at', 'total'])->orderBy('accepted_at')
            ->each(function (object $row) use (&$out): void {
                $key = substr((string) $row->accepted_at, 0, 7);
                if (isset($out[$key])) {
                    $out[$key] += (float) $row->total;
                }
            }, 500);

        return array_map(fn (float $v): float => round($v, 2), $out);
    }

    /**
     * Per-employee activity in the period.
     *
     * @return array<int, array{user: string, stage_moves: int, communications: int, quotes_sent: int, tasks_done: int, open_leads: int}>
     */
    public function employeeActivity(?string $period): array
    {
        [$from, $to] = self::range($period);

        $count = fn ($query, string $column): array => $query->whereNotNull($column)->groupBy($column)
            ->select($column, DB::raw('COUNT(*) as total'))->pluck('total', $column)->all();

        $moves = $count(LeadStageChange::query()->toBase()->whereBetween('created_at', [$from, $to]), 'user_id');
        $comms = $count(Communication::query()->toBase()->whereBetween('occurred_at', [$from, $to]), 'user_id');
        $quotes = $count(Quote::query()->toBase()->whereBetween('sent_at', [$from, $to]), 'created_by');
        $tasks = $count(Task::query()->toBase()->whereBetween('completed_at', [$from, $to]), 'assigned_to');
        $open = $count(Lead::query()->toBase()->whereNull('closed_at'), 'assigned_to');

        return User::query()->active()->orderBy('name')->get(['id', 'name'])
            ->map(fn (User $user): array => [
                'user' => $user->name,
                'stage_moves' => (int) ($moves[$user->id] ?? 0),
                'communications' => (int) ($comms[$user->id] ?? 0),
                'quotes_sent' => (int) ($quotes[$user->id] ?? 0),
                'tasks_done' => (int) ($tasks[$user->id] ?? 0),
                'open_leads' => (int) ($open[$user->id] ?? 0),
            ])
            ->filter(fn (array $row): bool => array_sum(array_slice($row, 1)) > 0)
            ->values()->all();
    }

    /** @return array{open: int, overdue: int, today: int} */
    public function myTasks(User $user): array
    {
        $now = CarbonImmutable::now();

        $row = Task::query()->toBase()->where('assigned_to', $user->getKey())->whereNull('completed_at')
            ->selectRaw('COUNT(*) as open')
            ->selectRaw('SUM(CASE WHEN due_at IS NOT NULL AND due_at < ? THEN 1 ELSE 0 END) as overdue', [$now])
            ->selectRaw('SUM(CASE WHEN due_at BETWEEN ? AND ? THEN 1 ELSE 0 END) as today', [$now->startOfDay(), $now->endOfDay()])
            ->first();

        return ['open' => (int) ($row->open ?? 0), 'overdue' => (int) ($row->overdue ?? 0), 'today' => (int) ($row->today ?? 0)];
    }
}
