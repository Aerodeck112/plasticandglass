<?php

namespace App\Filament\Pages\System;

use App\Services\Analytics\AnalyticsReport;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Sistem → Analytics: internal, first-party statistics (events, landing pages, lead sources / UTM, funnel).
 * Gated by `analytics.view`. No external services, no personal data.
 */
class AnalyticsDashboard extends Page
{
    protected string $view = 'filament.system.analytics';

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-presentation-chart-line';

    protected static ?string $navigationLabel = 'Analytics';

    protected static ?string $title = 'Analytics (statistici interne)';

    protected static ?string $slug = 'system/analytics';

    protected static ?int $navigationSort = 15;

    /** @var array<string, mixed>|null */
    public ?array $range = [];

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user !== null && $user->can('analytics.view');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->form->fill([
            'from' => now()->subDays(29)->format('Y-m-d'),
            'to' => now()->format('Y-m-d'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('range')->components([
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                DatePicker::make('from')->label('De la')->native(false)->displayFormat('d.m.Y')->required()->maxDate(now())->live(),
                DatePicker::make('to')->label('Până la')->native(false)->displayFormat('d.m.Y')->required()->maxDate(now())->live(),
            ]),
        ]);
    }

    public function preset(int $days): void
    {
        $days = max(1, min(730, $days));

        $this->form->fill([
            'from' => now()->subDays($days - 1)->format('Y-m-d'),
            'to' => now()->format('Y-m-d'),
        ]);
    }

    public function getReport(): AnalyticsReport
    {
        abort_unless(static::canAccess(), 403);

        try {
            $from = Carbon::parse($this->range['from'] ?? now()->subDays(29));
            $to = Carbon::parse($this->range['to'] ?? now());
        } catch (\Throwable) {
            $from = now()->subDays(29);
            $to = now();
        }

        return AnalyticsReport::between($from, $to);
    }
}
