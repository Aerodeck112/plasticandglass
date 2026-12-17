<?php

namespace App\Services\Ai\Crm;

use App\Enums\LeadType;
use App\Enums\QuoteStatus;
use App\Models\Appointment;
use App\Models\Claim;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Period KPIs computed by code (never by the model), limited to the modules the user may view.
 */
class KpiCalculator
{
    /**
     * @return array<string, mixed>
     */
    public function forPeriod(User $user, Carbon $from, Carbon $to): array
    {
        $out = ['period' => ['from' => $from->format('d.m.Y'), 'to' => $to->format('d.m.Y')]];

        if ($user->can('leads.view')) {
            $leads = Lead::query()->whereBetween('created_at', [$from, $to]);
            $total = (clone $leads)->count();
            $won = Lead::query()->won()->whereBetween('closed_at', [$from, $to])->count();
            $lost = Lead::query()->lost()->whereBetween('closed_at', [$from, $to])->count();

            $contacted = (clone $leads)->whereNotNull('contacted_at')->get(['created_at', 'contacted_at']);
            $hours = $contacted->map(fn (Lead $lead): float => max(0, $lead->created_at->diffInMinutes($lead->contacted_at) / 60));

            $out['leads'] = [
                'new' => $total,
                'by_type' => $this->labelled((clone $leads)->selectRaw('type, COUNT(*) AS aggregate')->groupBy('type')->toBase()->pluck('aggregate', 'type')->all(), LeadType::class),
                'by_source' => (clone $leads)->selectRaw("COALESCE(source, 'necunoscut') AS source_name, COUNT(*) AS aggregate")->groupBy('source_name')->toBase()->pluck('aggregate', 'source_name')->map(fn ($v) => (int) $v)->all(),
                'contacted' => $contacted->count(),
                'not_contacted' => $total - $contacted->count(),
                'avg_hours_to_first_contact' => $hours->isEmpty() ? null : round((float) $hours->avg(), 1),
                'won' => $won,
                'lost' => $lost,
                'win_rate_percent' => ($won + $lost) > 0 ? round(100 * $won / ($won + $lost), 1) : null,
                'open_now' => Lead::query()->open()->count(),
                'open_uncontacted_now' => Lead::query()->open()->whereNull('contacted_at')->count(),
            ];
        }

        if ($user->can('quotes.view')) {
            $quotes = Quote::query()->whereBetween('created_at', [$from, $to]);
            $accepted = Quote::query()->where('status', QuoteStatus::Accepted->value)->whereBetween('accepted_at', [$from, $to]);

            $out['quotes'] = [
                'created' => (clone $quotes)->count(),
                'sent' => Quote::query()->whereBetween('sent_at', [$from, $to])->count(),
                'accepted' => (clone $accepted)->count(),
                'rejected' => Quote::query()->whereBetween('rejected_at', [$from, $to])->count(),
                'accepted_total' => round((float) (clone $accepted)->sum('total'), 2),
            ];
        }

        if ($user->can('appointments.view')) {
            $out['appointments'] = ['created' => Appointment::query()->whereBetween('created_at', [$from, $to])->count()];
        }

        if ($user->can('claims.view')) {
            $out['claims'] = ['opened' => Claim::query()->whereBetween('created_at', [$from, $to])->count()];
        }

        return $out;
    }

    /**
     * Funnel and loss analysis for the commercial suggestions (leads.view required by the caller).
     *
     * @return array<string, mixed>
     */
    public function funnel(Carbon $from, Carbon $to): array
    {
        $leads = Lead::query()->whereBetween('created_at', [$from, $to]);

        $byStage = (clone $leads)->with('stage')->get()->groupBy(fn (Lead $lead) => $lead->stage?->name ?? '—')->map->count()->all();

        $lostReasons = Lead::query()->lost()->whereBetween('closed_at', [$from, $to])
            ->whereNotNull('lost_reason')->pluck('lost_reason')
            ->map(fn ($reason) => mb_substr(trim((string) $reason), 0, 80))
            ->countBy()->sortDesc()->take(8)->all();

        $staleOpen = Lead::query()->open()->where('created_at', '<', now()->subDays(7))->count();

        $sources = [];

        foreach ((clone $leads)->with('stage')->get()->groupBy(fn (Lead $lead) => $lead->source ?: 'necunoscut') as $source => $group) {
            $won = $group->filter(fn (Lead $lead) => (bool) $lead->stage?->is_won)->count();
            $sources[$source] = ['leads' => $group->count(), 'won' => $won];
        }

        return [
            'period' => ['from' => $from->format('d.m.Y'), 'to' => $to->format('d.m.Y')],
            'leads_by_current_stage' => $byStage,
            'lost_reasons' => $lostReasons,
            'open_older_than_7_days' => $staleOpen,
            'open_uncontacted' => Lead::query()->open()->whereNull('contacted_at')->count(),
            'by_source' => $sources,
        ];
    }

    /**
     * Resolve a period from tool arguments: explicit from/to (Y-m-d) or a preset.
     *
     * @param  array<string, mixed>  $args
     * @return array{0: Carbon, 1: Carbon}
     */
    public function period(array $args): array
    {
        $parse = function (mixed $value): ?Carbon {
            try {
                return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? Carbon::createFromFormat('Y-m-d', $value, 'Europe/Bucharest') : null;
            } catch (\Throwable) {
                return null;
            }
        };

        $from = $parse($args['from'] ?? null);
        $to = $parse($args['to'] ?? null);

        if ($from && $to && $from->lte($to)) {
            return [$from->startOfDay(), $to->endOfDay()];
        }

        $now = Carbon::now('Europe/Bucharest');

        return match ((string) ($args['preset'] ?? 'this_month')) {
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            'last_7_days' => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()],
            'last_30_days' => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
            'this_year' => [$now->copy()->startOfYear(), $now->copy()->endOfDay()],
            default => [$now->copy()->startOfMonth(), $now->copy()->endOfDay()],
        };
    }

    /**
     * @param  array<string, mixed>  $counts
     * @param  class-string  $enum
     * @return array<string, int>
     */
    protected function labelled(array $counts, string $enum): array
    {
        $out = [];

        foreach ($counts as $value => $count) {
            $out[$enum::tryFrom((string) $value)?->label() ?? (string) $value] = (int) $count;
        }

        return $out;
    }
}
