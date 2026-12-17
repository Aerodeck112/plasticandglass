<x-filament-panels::page>
    @php
        $report = $this->getReport();
        $totals = $report->totals();
        $series = $report->overTime();
        $maxSeries = max(1, collect($series['rows'])->max(fn ($r) => $r['page_views'] + $r['other']) ?? 1);
        $funnel = $report->funnel();
        $maxFunnel = max(1, collect($funnel)->max('total') ?? 1);
        $bar = fn (int $value, int $max): string => 'width:'.max($value > 0 ? 2 : 0, round($value / max(1, $max) * 100, 1)).'%;';
        $cell = 'padding:.4rem .5rem;';
        $num = 'padding:.4rem .5rem;text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap;';
        $head = 'text-align:left;border-bottom:1px solid rgba(127,127,127,.3);';
        $row = 'border-bottom:1px solid rgba(127,127,127,.15);';
    @endphp

    <x-filament::section>
        <div style="display:grid;gap:.75rem;">
            {{ $this->form }}
            <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
                @foreach ([7 => '7 zile', 30 => '30 de zile', 90 => '90 de zile', 365 => '12 luni'] as $days => $label)
                    <x-filament::button size="xs" color="gray" wire:click="preset({{ $days }})">{{ $label }}</x-filament::button>
                @endforeach
            </div>
            <p style="font-size:.8rem;opacity:.7;">{{ __('system.analytics.privacy_note') }}</p>
        </div>
    </x-filament::section>

    <div style="display:grid;gap:1rem;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));">
        @foreach (['page_views', 'visitors', 'events', 'leads', 'quotes', 'accepted_quotes'] as $key)
            <x-filament::section>
                <div style="font-size:.8rem;opacity:.7;">{{ __('system.analytics.totals.'.$key) }}</div>
                <div style="font-size:1.6rem;font-weight:700;font-variant-numeric:tabular-nums;">{{ number_format($totals[$key], 0, ',', '.') }}</div>
            </x-filament::section>
        @endforeach
    </div>

    <x-filament::section>
        <x-slot name="heading">{{ __('system.analytics.over_time') }}</x-slot>
        <x-slot name="description">{{ $series['bucket'] === 'week' ? __('system.analytics.bucket_week') : __('system.analytics.bucket_day') }}</x-slot>

        @if ($totals['events'] === 0 && $totals['leads'] === 0)
            <p>{{ __('system.analytics.empty') }}</p>
        @else
            <div style="overflow-x:auto;max-height:28rem;overflow-y:auto;">
                <table style="width:100%;border-collapse:collapse;font-size:.8rem;">
                    <thead>
                        <tr style="{{ $head }}">
                            <th style="{{ $cell }}">{{ __('system.analytics.columns.period') }}</th>
                            <th style="{{ $cell }}width:55%;">{{ __('system.analytics.columns.events') }}</th>
                            <th style="{{ $num }}">{{ __('system.analytics.totals.page_views') }}</th>
                            <th style="{{ $num }}">{{ __('system.analytics.columns.other_events') }}</th>
                            <th style="{{ $num }}">{{ __('system.analytics.totals.leads') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($series['rows'] as $point)
                            <tr style="{{ $row }}">
                                <td style="{{ $cell }}white-space:nowrap;">{{ $point['label'] }}</td>
                                <td style="{{ $cell }}">
                                    <div role="img" aria-label="{{ $point['page_views'] + $point['other'] }}" style="display:flex;height:.8rem;background:rgba(127,127,127,.12);border-radius:2px;overflow:hidden;">
                                        <span style="{{ $bar($point['page_views'], $maxSeries) }}background:#2563eb;"></span>
                                        <span style="{{ $bar($point['other'], $maxSeries) }}background:#d97706;margin-left:1px;"></span>
                                    </div>
                                </td>
                                <td style="{{ $num }}">{{ $point['page_views'] }}</td>
                                <td style="{{ $num }}">{{ $point['other'] }}</td>
                                <td style="{{ $num }}">{{ $point['leads'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div style="display:flex;gap:1rem;font-size:.75rem;margin-top:.5rem;">
                <span><span style="display:inline-block;width:.7rem;height:.7rem;background:#2563eb;border-radius:2px;"></span> {{ __('system.analytics.totals.page_views') }}</span>
                <span><span style="display:inline-block;width:.7rem;height:.7rem;background:#d97706;border-radius:2px;"></span> {{ __('system.analytics.columns.other_events') }}</span>
            </div>
        @endif
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">{{ __('system.analytics.funnel.heading') }}</x-slot>
        <div style="display:grid;gap:.6rem;">
            @foreach ($funnel as $step)
                <div>
                    <div style="display:flex;justify-content:space-between;font-size:.875rem;">
                        <span>{{ $step['label'] }}</span>
                        <span style="font-variant-numeric:tabular-nums;">
                            <strong>{{ number_format($step['total'], 0, ',', '.') }}</strong>
                            @if ($step['rate'] !== null)
                                <span style="opacity:.7;">({{ number_format($step['rate'], 1, ',', '.') }}% {{ __('system.analytics.funnel.of_previous') }})</span>
                            @endif
                        </span>
                    </div>
                    <div style="height:.8rem;background:rgba(127,127,127,.12);border-radius:2px;overflow:hidden;">
                        <div style="{{ $bar($step['total'], $maxFunnel) }}height:100%;background:#2563eb;"></div>
                    </div>
                </div>
            @endforeach
        </div>
    </x-filament::section>

    <div style="display:grid;gap:1.5rem;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));">
        @foreach ([
            'landing' => [__('system.analytics.top_landing'), $report->topLandingPages(), 'path'],
            'pages' => [__('system.analytics.top_pages'), $report->topPages(), 'path'],
            'lead_landing' => [__('system.analytics.lead_landing'), $report->leadLandingPages(), 'path'],
            'events' => [__('system.analytics.top_events'), $report->topEvents(), 'name'],
        ] as [$heading, $rows, $field])
            <x-filament::section>
                <x-slot name="heading">{{ $heading }}</x-slot>
                @if ($rows === [])
                    <p style="font-size:.875rem;opacity:.7;">{{ __('system.analytics.no_data') }}</p>
                @else
                    <table style="width:100%;border-collapse:collapse;font-size:.85rem;">
                        @foreach ($rows as $item)
                            <tr style="{{ $row }}">
                                <td style="{{ $cell }}word-break:break-all;">{{ $item[$field] }}</td>
                                <td style="{{ $num }}">{{ number_format($item['total'], 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </table>
                @endif
            </x-filament::section>
        @endforeach
    </div>

    <x-filament::section>
        <x-slot name="heading">{{ __('system.analytics.lead_sources') }}</x-slot>
        @php($sources = $report->leadSources())
        @if ($sources === [])
            <p style="font-size:.875rem;opacity:.7;">{{ __('system.analytics.no_data') }}</p>
        @else
            <div style="overflow-x:auto;">
                <table style="width:100%;border-collapse:collapse;font-size:.85rem;">
                    <thead><tr style="{{ $head }}">
                        <th style="{{ $cell }}">{{ __('system.analytics.columns.source') }}</th>
                        <th style="{{ $num }}">{{ __('system.analytics.totals.leads') }}</th>
                        <th style="{{ $num }}">{{ __('system.analytics.columns.with_quote') }}</th>
                        <th style="{{ $num }}">{{ __('system.analytics.columns.accepted') }}</th>
                        <th style="{{ $num }}">{{ __('system.analytics.columns.conversion') }}</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($sources as $item)
                            <tr style="{{ $row }}">
                                <td style="{{ $cell }}">{{ $item['source'] }}</td>
                                <td style="{{ $num }}">{{ $item['leads'] }}</td>
                                <td style="{{ $num }}">{{ $item['with_quote'] }}</td>
                                <td style="{{ $num }}">{{ $item['accepted'] }}</td>
                                <td style="{{ $num }}">{{ number_format($item['accepted'] / max(1, $item['leads']) * 100, 1, ',', '.') }}%</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">{{ __('system.analytics.utm') }}</x-slot>
        @php($utm = $report->utmAttribution())
        @if ($utm === [])
            <p style="font-size:.875rem;opacity:.7;">{{ __('system.analytics.no_utm') }}</p>
        @else
            <div style="overflow-x:auto;">
                <table style="width:100%;border-collapse:collapse;font-size:.85rem;">
                    <thead><tr style="{{ $head }}">
                        <th style="{{ $cell }}">utm_source</th>
                        <th style="{{ $cell }}">utm_medium</th>
                        <th style="{{ $cell }}">utm_campaign</th>
                        <th style="{{ $num }}">{{ __('system.analytics.totals.leads') }}</th>
                        <th style="{{ $num }}">{{ __('system.analytics.columns.with_quote') }}</th>
                        <th style="{{ $num }}">{{ __('system.analytics.columns.accepted') }}</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($utm as $item)
                            <tr style="{{ $row }}">
                                <td style="{{ $cell }}">{{ $item['utm_source'] }}</td>
                                <td style="{{ $cell }}">{{ $item['utm_medium'] }}</td>
                                <td style="{{ $cell }}">{{ $item['utm_campaign'] }}</td>
                                <td style="{{ $num }}">{{ $item['leads'] }}</td>
                                <td style="{{ $num }}">{{ $item['with_quote'] }}</td>
                                <td style="{{ $num }}">{{ $item['accepted'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
