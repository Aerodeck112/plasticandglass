<?php

namespace App\Services\Ai\Crm\Tools;

use App\Models\Lead;
use App\Models\User;
use App\Services\Ai\Crm\LeadData;
use App\Services\Ai\Crm\LeadScorer;
use App\Services\Ai\Crm\ToolResult;

class PrioritizeLeadsTool extends Tool
{
    public function __construct(protected LeadScorer $scorer) {}

    public function name(): string
    {
        return 'prioritize_open_leads';
    }

    public function description(): string
    {
        return 'Rank the open leads by a priority score computed by the system (age, not yet contacted, priority, estimated value, overdue) with the reasons for each score.';
    }

    public function label(): string
    {
        return __('ai.crm.tools.prioritize_open_leads');
    }

    public function schema(): array
    {
        return $this->objectSchema(['limit' => ['type' => 'integer', 'description' => 'How many leads (1-20)']]);
    }

    public function permissions(): array
    {
        return ['leads.view'];
    }

    public function quick(): bool
    {
        return true;
    }

    protected function handle(User $user, array $args): ToolResult
    {
        $leads = Lead::query()->open()->with(['stage', 'service', 'vehicle', 'customer'])->latest('id')->limit(300)->get();

        if ($leads->isEmpty()) {
            return new ToolResult(__('ai.crm.no_open_leads'), ['leads' => []]);
        }

        $ranked = $this->scorer->rank($leads)->take($this->limit($args));
        $pii = [];
        $rows = [];
        $lines = [__('ai.crm.prioritized_heading', ['count' => $ranked->count(), 'total' => $leads->count()])];

        foreach ($ranked as $position => $row) {
            $rows[] = LeadData::forModel($row['lead']) + ['score' => $row['score'], 'reasons' => $row['reasons']];
            $pii = array_merge_recursive($pii, LeadData::pii($row['lead']));
            $lines[] = ($position + 1).'. ['.$row['score'].'] '.LeadData::line($row['lead'])
                .($row['reasons'] ? "\n   ".implode('; ', $row['reasons']) : '');
        }

        return new ToolResult(implode("\n", $lines), ['open_leads_total' => $leads->count(), 'leads' => $rows], $pii);
    }
}
