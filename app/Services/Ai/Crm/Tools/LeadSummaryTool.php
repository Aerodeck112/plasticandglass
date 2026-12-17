<?php

namespace App\Services\Ai\Crm\Tools;

use App\Models\User;
use App\Services\Ai\Crm\LeadData;
use App\Services\Ai\Crm\ToolResult;

class LeadSummaryTool extends Tool
{
    public function name(): string
    {
        return 'lead_summary';
    }

    public function description(): string
    {
        return 'Get the details of one lead (request) by its reference, e.g. PG-L-2027-000123, to summarise it or to draft a reply e-mail. Returns the fields the user is allowed to see.';
    }

    public function label(): string
    {
        return __('ai.crm.tools.lead_summary');
    }

    public function schema(): array
    {
        return $this->objectSchema(['reference' => ['type' => 'string', 'description' => 'Lead reference']], ['reference']);
    }

    public function permissions(): array
    {
        return ['leads.view'];
    }

    protected function handle(User $user, array $args): ToolResult
    {
        $lead = LeadData::find((string) ($args['reference'] ?? ''));

        if ($lead === null) {
            return ToolResult::error(__('ai.crm.lead_not_found'));
        }

        $data = LeadData::forModel($lead);

        $data['recent_communications'] = $lead->communications()
            ->latest('occurred_at')
            ->limit(5)
            ->get()
            ->map(fn ($c): array => [
                'date' => $c->occurred_at?->format('d.m.Y'),
                'channel' => $c->channel?->label(),
                'direction' => $c->direction?->label(),
                'subject' => $c->subject,
            ])
            ->all();

        $data['quotes'] = $user->can('quotes.view')
            ? $lead->quotes()->get()->map(fn ($q): array => ['number' => $q->number, 'status' => $q->status?->label(), 'total' => (float) $q->total])->all()
            : [];

        $lines = [__('ai.crm.lead_heading', ['reference' => $lead->reference])];

        foreach (['type', 'title', 'stage', 'priority', 'source', 'created_at', 'service', 'vehicle', 'contact_name', 'estimated_value', 'due_at'] as $key) {
            if (isset($data[$key])) {
                $lines[] = '- '.__('ai.crm.fields.'.$key).': '.$data[$key];
            }
        }

        $lines[] = '- '.__('ai.crm.fields.contacted').': '.($lead->contacted_at ? __('ai.crm.yes').' ('.$data['contacted_at'].')' : __('ai.crm.no'));

        if (! empty($data['description'])) {
            $lines[] = '- '.__('ai.crm.fields.description').': '.$data['description'];
        }

        return new ToolResult(implode("\n", $lines), $data, LeadData::pii($lead));
    }
}
