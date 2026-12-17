<?php

namespace App\Services\Analytics;

use App\Enums\QuoteStatus;
use App\Models\AnalyticsEvent;
use App\Models\Lead;
use App\Models\Quote;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Read side of the internal analytics page. Portable SQL only (MySQL / MariaDB / SQLite), no external service.
 * All numbers are aggregates; nothing here exposes a person.
 */
class AnalyticsReport
{
    public function __construct(protected CarbonImmutable $from, protected CarbonImmutable $to) {}

    public static function between(\DateTimeInterface|string $from, \DateTimeInterface|string $to): self
    {
        $from = CarbonImmutable::parse($from, config('app.timezone'))->startOfDay();
        $to = CarbonImmutable::parse($to, config('app.timezone'))->endOfDay();

        if ($from->gt($to)) {
            [$from, $to] = [$to->startOfDay(), $from->endOfDay()];
        }

        // Keep reports bounded (2 years).
        if ($from->lt($to->subYears(2))) {
            $from = $to->subYears(2)->startOfDay();
        }

        return new self($from, $to);
    }

    public function from(): CarbonImmutable
    {
        return $this->from;
    }

    public function to(): CarbonImmutable
    {
        return $this->to;
    }

    /**
     * @return array{events: int, page_views: int, visitors: int, leads: int, quotes: int, accepted_quotes: int}
     */
    public function totals(): array
    {
        return [
            'events' => $this->events()->count(),
            'page_views' => $this->events()->where('name', EventRecorder::PAGE_VIEW)->count(),
            'visitors' => $this->events()->whereNotNull('session_hash')->distinct()->count('session_hash'),
            'leads' => $this->leads()->count(),
            'quotes' => Quote::query()->whereBetween('created_at', [$this->from, $this->to])->count(),
            'accepted_quotes' => Quote::query()->whereBetween('accepted_at', [$this->from, $this->to])->count(),
        ];
    }

    /**
     * Daily series (weekly buckets when the range exceeds 92 days).
     *
     * @return array{bucket: string, rows: array<int, array{label: string, page_views: int, other: int, leads: int}>}
     */
    public function overTime(): array
    {
        $weekly = $this->from->diffInDays($this->to) > 92;

        $events = $this->events()
            ->selectRaw('date(created_at) as day, name, count(*) as total')
            ->groupBy('day', 'name')
            ->toBase()->get();

        $leads = $this->leads()
            ->selectRaw('date(created_at) as day, count(*) as total')
            ->groupBy('day')
            ->toBase()->get();

        $rows = [];
        $key = fn (CarbonImmutable $date): string => $weekly ? $date->startOfWeek()->format('Y-m-d') : $date->format('Y-m-d');

        foreach (CarbonPeriod::create($this->from->startOfDay(), '1 day', $this->to->startOfDay()) as $date) {
            $date = CarbonImmutable::instance($date);
            $bucket = $key($date);

            $rows[$bucket] ??= [
                'label' => $weekly ? 'săpt. '.$date->startOfWeek()->format('d.m') : $date->format('d.m'),
                'page_views' => 0,
                'other' => 0,
                'leads' => 0,
            ];
        }

        foreach ($events as $row) {
            $bucket = $key(CarbonImmutable::parse($row->day));

            if (isset($rows[$bucket])) {
                $rows[$bucket][$row->name === EventRecorder::PAGE_VIEW ? 'page_views' : 'other'] += (int) $row->total;
            }
        }

        foreach ($leads as $row) {
            $bucket = $key(CarbonImmutable::parse($row->day));

            if (isset($rows[$bucket])) {
                $rows[$bucket]['leads'] += (int) $row->total;
            }
        }

        return ['bucket' => $weekly ? 'week' : 'day', 'rows' => array_values($rows)];
    }

    /**
     * @return array<int, array{name: string, total: int}>
     */
    public function topEvents(int $limit = 10): array
    {
        return $this->events()
            ->selectRaw('name, count(*) as total')
            ->groupBy('name')->orderByDesc('total')->limit($limit)
            ->toBase()->get()
            ->map(fn ($row): array => ['name' => (string) $row->name, 'total' => (int) $row->total])->all();
    }

    /**
     * First page seen by each anonymous visitor-day (entry pages).
     *
     * @return array<int, array{path: string, total: int}>
     */
    public function topLandingPages(int $limit = 10): array
    {
        $firstIds = DB::table('analytics_events')
            ->selectRaw('min(id)')
            ->where('name', EventRecorder::PAGE_VIEW)
            ->whereNotNull('session_hash')
            ->whereBetween('created_at', [$this->from, $this->to])
            ->groupBy('session_hash');

        return AnalyticsEvent::query()
            ->whereIn('id', $firstIds)
            ->whereNotNull('path')
            ->selectRaw('path, count(*) as total')
            ->groupBy('path')->orderByDesc('total')->limit($limit)
            ->toBase()->get()
            ->map(fn ($row): array => ['path' => (string) $row->path, 'total' => (int) $row->total])->all();
    }

    /**
     * @return array<int, array{path: string, total: int}>
     */
    public function topPages(int $limit = 10): array
    {
        return $this->events()
            ->where('name', EventRecorder::PAGE_VIEW)->whereNotNull('path')
            ->selectRaw('path, count(*) as total')
            ->groupBy('path')->orderByDesc('total')->limit($limit)
            ->toBase()->get()
            ->map(fn ($row): array => ['path' => (string) $row->path, 'total' => (int) $row->total])->all();
    }

    /**
     * Leads by `source` with how many got a quote and how many an accepted quote.
     *
     * @return array<int, array{source: string, leads: int, with_quote: int, accepted: int}>
     */
    public function leadSources(): array
    {
        return $this->attribution(['source']);
    }

    /**
     * Leads by UTM source / medium / campaign (only leads that carry UTM data).
     *
     * @return array<int, array{utm_source: string, utm_medium: string, utm_campaign: string, leads: int, with_quote: int, accepted: int}>
     */
    public function utmAttribution(int $limit = 20): array
    {
        return array_slice($this->attribution(['utm_source', 'utm_medium', 'utm_campaign'], fn (Builder $q) => $q->whereNotNull('utm_source')), 0, $limit);
    }

    /**
     * Landing pages recorded on leads (which page converted).
     *
     * @return array<int, array{path: string, total: int}>
     */
    public function leadLandingPages(int $limit = 10): array
    {
        return $this->leads()->whereNotNull('landing_page')
            ->selectRaw('landing_page as path, count(*) as total')
            ->groupBy('landing_page')->orderByDesc('total')->limit($limit)
            ->toBase()->get()
            ->map(fn ($row): array => ['path' => (string) (parse_url((string) $row->path, PHP_URL_PATH) ?: $row->path), 'total' => (int) $row->total])->all();
    }

    /**
     * Conversion funnel: form start → form submit (when those events exist), lead → quote → accepted quote.
     *
     * @return array<int, array{key: string, label: string, total: int, rate: ?float}>
     */
    public function funnel(): array
    {
        $formStart = $this->events()->where('name', EventRecorder::FORM_START)->count();
        $formSubmit = $this->events()->where('name', EventRecorder::FORM_SUBMIT)->count();

        $leadIds = $this->leads()->select('id');
        $leads = $this->leads()->count();
        $withQuote = Quote::query()->whereIn('lead_id', $leadIds)->distinct()->count('lead_id');
        $accepted = Quote::query()->whereIn('lead_id', $leadIds)->where('status', QuoteStatus::Accepted->value)->distinct()->count('lead_id');

        $steps = [];

        if ($formStart > 0 || $formSubmit > 0) {
            $steps[] = ['key' => 'form_start', 'total' => $formStart];
            $steps[] = ['key' => 'form_submit', 'total' => $formSubmit];
        }

        $steps[] = ['key' => 'leads', 'total' => $leads];
        $steps[] = ['key' => 'with_quote', 'total' => $withQuote];
        $steps[] = ['key' => 'accepted', 'total' => $accepted];

        $out = [];
        $previous = null;

        foreach ($steps as $step) {
            $out[] = $step + [
                'label' => (string) __('system.analytics.funnel.'.$step['key']),
                'rate' => $previous !== null && $previous > 0 ? round(min(100, $step['total'] / $previous * 100), 1) : null,
            ];
            $previous = $step['total'];
        }

        return $out;
    }

    /**
     * @param  array<int, string>  $columns
     * @return array<int, array<string, mixed>>
     */
    protected function attribution(array $columns, ?callable $scope = null): array
    {
        $query = $this->leads();

        if ($scope) {
            $scope($query);
        }

        $rows = $query->get(array_merge(['id'], $columns));

        if ($rows->isEmpty()) {
            return [];
        }

        $quoted = [];
        $accepted = [];

        foreach ($rows->pluck('id')->chunk(1000) as $ids) {
            foreach (Quote::query()->whereIn('lead_id', $ids)->toBase()->get(['lead_id', 'status']) as $quote) {
                $quoted[$quote->lead_id] = true;

                if ($quote->status === QuoteStatus::Accepted->value) {
                    $accepted[$quote->lead_id] = true;
                }
            }
        }

        $groups = [];

        foreach ($rows as $lead) {
            $values = [];

            foreach ($columns as $column) {
                $values[$column] = filled($lead->{$column}) ? (string) $lead->{$column} : '(nespecificat)';
            }

            $key = implode('|', $values);
            $groups[$key] ??= $values + ['leads' => 0, 'with_quote' => 0, 'accepted' => 0];
            $groups[$key]['leads']++;
            $groups[$key]['with_quote'] += isset($quoted[$lead->id]) ? 1 : 0;
            $groups[$key]['accepted'] += isset($accepted[$lead->id]) ? 1 : 0;
        }

        usort($groups, fn (array $a, array $b): int => $b['leads'] <=> $a['leads']);

        return array_values($groups);
    }

    protected function events(): Builder
    {
        return AnalyticsEvent::query()->whereBetween('created_at', [$this->from, $this->to]);
    }

    protected function leads(): Builder
    {
        return Lead::query()->whereBetween('created_at', [$this->from, $this->to]);
    }
}
