<?php

namespace App\Filament\Widgets;

use App\Services\Crm\DashboardStats;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

class LeadSourcesChart extends ChartWidget
{
    use InteractsWithPageFilters;

    protected static bool $isDiscovered = false;

    protected static ?int $sort = 20;

    protected ?string $heading = 'Surse de trafic (lead-uri)';

    protected ?string $maxHeight = '280px';

    public static function canView(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->can('dashboard.view') && $user->can('leads.view'));
    }

    public function getDescription(): ?string
    {
        return DashboardStats::periodLabel($this->pageFilters['period'] ?? null).' · după sursa UTM, apoi sursa solicitării';
    }

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getData(): array
    {
        $sources = app(DashboardStats::class)->sources($this->pageFilters['period'] ?? null);
        $palette = ['#f59e0b', '#3b82f6', '#10b981', '#ef4444', '#8b5cf6', '#14b8a6', '#f97316', '#64748b', '#ec4899', '#84cc16'];

        return [
            'datasets' => [[
                'label' => 'Lead-uri',
                'data' => array_values($sources),
                'backgroundColor' => array_slice($palette, 0, max(1, count($sources))),
            ]],
            'labels' => array_keys($sources),
        ];
    }
}
