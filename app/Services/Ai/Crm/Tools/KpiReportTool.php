<?php

namespace App\Services\Ai\Crm\Tools;

use App\Models\User;
use App\Services\Ai\Crm\KpiCalculator;
use App\Services\Ai\Crm\ToolResult;

class KpiReportTool extends Tool
{
    public function __construct(protected KpiCalculator $kpis) {}

    public function name(): string
    {
        return 'kpi_report';
    }

    public function description(): string
    {
        return 'Get the KPIs of a period (new leads, contact rate, won/lost, quotes, appointments, claims) computed by the system. Use these numbers exactly as given; never estimate or invent figures.';
    }

    public function label(): string
    {
        return __('ai.crm.tools.kpi_report');
    }

    public function schema(): array
    {
        return $this->objectSchema([
            'preset' => ['type' => 'string', 'enum' => ['this_month', 'last_month', 'last_7_days', 'last_30_days', 'this_year']],
            'from' => ['type' => 'string', 'description' => 'YYYY-MM-DD (optional, with "to")'],
            'to' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
        ]);
    }

    public function permissions(): array
    {
        return ['dashboard.view'];
    }

    public function quick(): bool
    {
        return true;
    }

    protected function handle(User $user, array $args): ToolResult
    {
        [$from, $to] = $this->kpis->period($args);
        $data = $this->kpis->forPeriod($user, $from, $to);

        if (count($data) === 1) {
            return ToolResult::error(__('ai.crm.kpi_no_access'));
        }

        $lines = [__('ai.crm.kpi_heading', $data['period'])];

        foreach (['leads', 'quotes', 'appointments', 'claims'] as $section) {
            if (! isset($data[$section])) {
                continue;
            }

            $lines[] = '';
            $lines[] = __('ai.crm.kpi.sections.'.$section).':';

            foreach ($data[$section] as $key => $value) {
                if (is_array($value)) {
                    $value = $value === [] ? '—' : implode(', ', array_map(fn ($k, $v) => $k.': '.$v, array_keys($value), $value));
                }

                $lines[] = '- '.__('ai.crm.kpi.'.$key).': '.($value ?? '—');
            }
        }

        return new ToolResult(implode("\n", $lines), $data);
    }
}
