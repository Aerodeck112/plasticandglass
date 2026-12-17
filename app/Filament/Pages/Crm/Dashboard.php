<?php

namespace App\Filament\Pages\Crm;

use App\Filament\Widgets\CommercialPerformanceChart;
use App\Filament\Widgets\CrmKpiWidget;
use App\Filament\Widgets\EmployeeActivityWidget;
use App\Filament\Widgets\LeadSourcesChart;
use App\Filament\Widgets\MyTasksWidget;
use App\Services\Crm\DashboardStats;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Operational dashboard (replaces Filament's default one). Requires `dashboard.view`; each widget additionally
 * checks the permission of the module it reports on.
 */
class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    protected static ?string $title = 'Panou de control';

    protected static ?string $navigationLabel = 'Panou de control';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('dashboard.view');
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                Select::make('period')->label('Perioadă')->options(DashboardStats::PERIODS)
                    ->default(DashboardStats::DEFAULT_PERIOD)->selectablePlaceholder(false),
            ])->columns(3),
        ]);
    }

    public function getWidgets(): array
    {
        return [
            CrmKpiWidget::class,
            LeadSourcesChart::class,
            CommercialPerformanceChart::class,
            EmployeeActivityWidget::class,
            MyTasksWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return 2;
    }
}
