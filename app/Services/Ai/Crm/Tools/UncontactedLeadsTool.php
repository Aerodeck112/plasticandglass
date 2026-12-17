<?php

namespace App\Services\Ai\Crm\Tools;

use App\Models\Lead;
use App\Models\User;
use App\Services\Ai\Crm\LeadData;
use App\Services\Ai\Crm\ToolResult;

class UncontactedLeadsTool extends Tool
{
    public function name(): string
    {
        return 'list_uncontacted_leads';
    }

    public function description(): string
    {
        return 'List open leads that nobody has contacted yet, oldest first.';
    }

    public function label(): string
    {
        return __('ai.crm.tools.list_uncontacted_leads');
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
        $query = Lead::query()->open()->whereNull('contacted_at');
        $total = (clone $query)->count();

        if ($total === 0) {
            return new ToolResult(__('ai.crm.no_uncontacted_leads'), ['leads' => [], 'total' => 0]);
        }

        $leads = $query->with(['stage', 'service', 'vehicle', 'customer'])->oldest('created_at')->limit($this->limit($args))->get();
        $pii = [];
        $lines = [__('ai.crm.uncontacted_heading', ['count' => $leads->count(), 'total' => $total])];

        foreach ($leads as $lead) {
            $pii = array_merge_recursive($pii, LeadData::pii($lead));
            $lines[] = '- '.LeadData::line($lead);
        }

        return new ToolResult(
            implode("\n", $lines),
            ['total' => $total, 'leads' => $leads->map(fn (Lead $lead): array => LeadData::forModel($lead))->all()],
            $pii,
        );
    }
}
