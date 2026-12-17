<?php

namespace App\Filament\Widgets;

use App\Services\Crm\DashboardStats;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

/**
 * Activity per employee in the selected period. Visible to users who manage people (users.view).
 */
class EmployeeActivityWidget extends Widget
{
    use InteractsWithPageFilters;

    protected static bool $isDiscovered = false;

    protected static ?int $sort = 40;

    protected string $view = 'filament.crm.widgets.employee-activity';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->can('dashboard.view') && $user->can('users.view'));
    }

    protected function getViewData(): array
    {
        $period = $this->pageFilters['period'] ?? null;

        return [
            'rows' => app(DashboardStats::class)->employeeActivity($period),
            'periodLabel' => DashboardStats::periodLabel($period),
        ];
    }
}
