<?php

namespace App\Filament\Widgets;

use App\Services\Crm\DashboardStats;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;

class CommercialPerformanceChart extends ChartWidget
{
    protected static bool $isDiscovered = false;

    protected static ?int $sort = 30;

    protected ?string $heading = 'Performanța comercială';

    protected ?string $description = 'Valoarea ofertelor acceptate pe lună (ultimele 12 luni, cu TVA)';

    protected ?string $maxHeight = '280px';

    public static function canView(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->can('dashboard.view') && $user->can('quotes.view'));
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $values = app(DashboardStats::class)->acceptedValueByMonth(12);

        return [
            'datasets' => [[
                'label' => 'Oferte acceptate ('.'RON'.')',
                'data' => array_values($values),
                'backgroundColor' => '#f59e0b',
            ]],
            'labels' => array_map(
                fn (string $month): string => CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->locale('ro')->isoFormat('MMM YY'),
                array_keys($values),
            ),
        ];
    }
}
