<?php

namespace App\Filament\Pages\Ai;

use App\Services\Ai\AiFeature;
use App\Services\Ai\AiSettings;
use App\Services\Ai\Usage\BudgetGuard;
use App\Services\Ai\Usage\UsageReport;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Utilizare și costuri AI: totals, by day / feature / user and budget bars.
 */
class AiUsageDashboard extends Page
{
    protected static ?string $slug = 'ai/utilizare';

    protected static string|UnitEnum|null $navigationGroup = 'Asistent AI';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?int $navigationSort = 40;

    protected static ?string $navigationLabel = 'Utilizare și costuri';

    protected static ?string $title = 'Utilizare și costuri AI';

    protected string $view = 'filament.ai.usage';

    /** Number of days shown (7, 30 or 90). */
    public int $days = 30;

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user !== null && ($user->can('settings.manage') || $user->can('ai_assistant.update'));
    }

    public function setDays(int $days): void
    {
        $this->days = in_array($days, [7, 30, 90], true) ? $days : 30;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $settings = app(AiSettings::class);
        $report = app(UsageReport::class);
        $guard = app(BudgetGuard::class);

        $to = Carbon::now()->endOfDay();
        $from = Carbon::now()->subDays($this->days - 1)->startOfDay();

        $budgets = [['title' => 'Global', 'rows' => $guard->status()['global']]];

        foreach (AiFeature::all() as $feature) {
            $rows = $guard->status($feature)['feature'];

            if ($rows !== []) {
                $budgets[] = ['title' => AiFeature::label($feature), 'rows' => $rows];
            }
        }

        return [
            'currency' => $settings->currency(),
            'totals' => $report->totals($from, $to),
            'byDay' => $report->byDay($from, $to),
            'byFeature' => $report->byFeature($from, $to),
            'byUser' => $report->byUser($from, $to),
            'budgets' => $budgets,
            'userBudget' => array_filter($settings->userBudget(), fn ($v) => $v !== null),
            'enabled' => $settings->masterEnabled(),
        ];
    }
}
