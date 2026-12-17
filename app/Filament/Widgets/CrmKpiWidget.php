<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Crm\MyTasks;
use App\Filament\Resources\Crm\Appointments\AppointmentResource;
use App\Filament\Resources\Crm\Claims\ClaimResource;
use App\Filament\Resources\Crm\Customers\CustomerResource;
use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Filament\Resources\Crm\Quotes\QuoteResource;
use App\Filament\Resources\Crm\WorkOrders\WorkOrderResource;
use App\Services\Crm\DashboardStats;
use App\Support\Money;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Dashboard KPIs. Every tile is shown only to users who may view the underlying module.
 */
class CrmKpiWidget extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static bool $isDiscovered = false;

    protected static ?int $sort = 10;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('dashboard.view');
    }

    protected function getHeading(): ?string
    {
        return 'Indicatori – '.mb_strtolower(DashboardStats::periodLabel($this->period()));
    }

    protected function period(): ?string
    {
        return $this->pageFilters['period'] ?? DashboardStats::DEFAULT_PERIOD;
    }

    protected function getStats(): array
    {
        $user = auth()->user();
        $can = fn (string $permission): bool => (bool) $user?->can($permission);
        $stats = app(DashboardStats::class);
        $period = $this->period();
        $tiles = [];

        if ($can('leads.view')) {
            $leads = $stats->leads($period);
            $conversion = $stats->conversion($period);
            $tiles[] = Stat::make('Lead-uri noi', $leads['new'])->icon('heroicon-o-inbox-arrow-down')->url(LeadResource::getUrl('index'));
            $tiles[] = Stat::make('Cereri de ofertă', $leads['quote_requests'])->icon('heroicon-o-document-text');
            $tiles[] = Stat::make('Solicitări în așteptare', $leads['uncontacted'])
                ->description('necontactate încă (toate perioadele)')->color($leads['uncontacted'] > 0 ? 'warning' : 'success')
                ->icon('heroicon-o-clock');
            $tiles[] = Stat::make('Rata de conversie', $conversion['rate'] === null ? '–' : number_format($conversion['rate'], 1, ',', '.').' %')
                ->description($conversion['won'].' câștigate / '.($conversion['won'] + $conversion['lost']).' închise')
                ->icon('heroicon-o-trophy');
        }

        if ($can('appointments.view')) {
            $appointments = $stats->appointments();
            $tiles[] = Stat::make('Programări azi', $appointments['today'])
                ->description($appointments['week'].' în această săptămână')->icon('heroicon-o-calendar')
                ->url(AppointmentResource::getUrl('index'));
        }

        if ($can('quotes.view')) {
            $quotes = $stats->quotes($period);
            $tiles[] = Stat::make('Oferte trimise', $quotes['sent'])->icon('heroicon-o-paper-airplane')->url(QuoteResource::getUrl('index'));
            $tiles[] = Stat::make('Oferte acceptate', $quotes['accepted'])
                ->description('valoare: '.Money::format($quotes['accepted_value']))->color('success')->icon('heroicon-o-check-badge');
        }

        if ($can('work_orders.view')) {
            $orders = $stats->workOrders($period);
            $tiles[] = Stat::make('Lucrări în desfășurare', $orders['in_progress'])
                ->description($orders['finished'].' finalizate în perioadă')->icon('heroicon-o-wrench-screwdriver')
                ->url(WorkOrderResource::getUrl('index'));
        }

        if ($can('claims.view')) {
            $tiles[] = Stat::make('Dosare de daună deschise', $stats->openClaims())->icon('heroicon-o-folder-open')->url(ClaimResource::getUrl('index'));
        }

        if ($can('customers.view')) {
            $tiles[] = Stat::make('Clienți activi', $stats->activeCustomers())->icon('heroicon-o-users')->url(CustomerResource::getUrl('index'));
        }

        if ($can('prospects.view')) {
            $tiles[] = Stat::make('Prospecte B2B', $stats->prospects())->icon('heroicon-o-building-office-2');
        }

        if ($user) {
            $tasks = $stats->myTasks($user);
            $tiles[] = Stat::make('Sarcinile mele', $tasks['open'])
                ->description($tasks['overdue'] > 0 ? $tasks['overdue'].' întârziate' : 'nicio sarcină întârziată')
                ->color($tasks['overdue'] > 0 ? 'danger' : 'success')->icon('heroicon-o-clipboard-document-check')
                ->url(MyTasks::getUrl());
        }

        return $tiles;
    }
}
