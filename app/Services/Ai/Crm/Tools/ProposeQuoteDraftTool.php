<?php

namespace App\Services\Ai\Crm\Tools;

use App\Enums\LineItemType;
use App\Models\User;
use App\Services\Ai\Crm\LeadData;
use App\Services\Ai\Crm\ToolResult;

/**
 * Prepares – but does NOT create – a draft quote for a lead. The user must click "Creează draft".
 * Prices are never proposed by the model: every line is created with unit price 0 for staff to fill in.
 */
class ProposeQuoteDraftTool extends Tool
{
    public const MAX_ITEMS = 15;

    public function name(): string
    {
        return 'propose_quote_draft';
    }

    public function description(): string
    {
        return 'Propose the line items of a DRAFT quote for a lead. Nothing is created: the user sees the proposal and must confirm it. Do not include prices – staff fill them in. Use the lead data only; do not invent work that the request does not mention.';
    }

    public function label(): string
    {
        return __('ai.crm.tools.propose_quote_draft');
    }

    public function schema(): array
    {
        return $this->objectSchema([
            'lead_reference' => ['type' => 'string'],
            'title' => ['type' => 'string', 'description' => 'Short quote title in Romanian'],
            'intro' => ['type' => 'string', 'description' => 'Optional introduction text in Romanian'],
            'items' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'description' => ['type' => 'string'],
                        'quantity' => ['type' => 'number'],
                        'unit' => ['type' => 'string', 'description' => 'e.g. buc, ore'],
                        'type' => ['type' => 'string', 'enum' => LineItemType::values()],
                    ],
                    'required' => ['description'],
                    'additionalProperties' => false,
                ],
            ],
        ], ['lead_reference', 'title', 'items']);
    }

    public function permissions(): array
    {
        return ['leads.view', 'quotes.create'];
    }

    protected function handle(User $user, array $args): ToolResult
    {
        $lead = LeadData::find((string) ($args['lead_reference'] ?? ''));

        if ($lead === null) {
            return ToolResult::error(__('ai.crm.lead_not_found'));
        }

        $items = [];

        foreach (array_slice((array) ($args['items'] ?? []), 0, self::MAX_ITEMS) as $item) {
            $description = trim(strip_tags((string) ($item['description'] ?? '')));

            if ($description === '') {
                continue;
            }

            $items[] = [
                'description' => mb_substr($description, 0, 500),
                'quantity' => max(0.01, min(9999, (float) ($item['quantity'] ?? 1))),
                'unit' => mb_substr(trim(strip_tags((string) ($item['unit'] ?? 'buc'))), 0, 16) ?: 'buc',
                'type' => LineItemType::tryFrom((string) ($item['type'] ?? ''))?->value ?? LineItemType::Service->value,
            ];
        }

        if ($items === []) {
            return ToolResult::error(__('ai.crm.proposal_empty'));
        }

        $title = mb_substr(trim(strip_tags((string) ($args['title'] ?? ''))), 0, 255) ?: __('ai.crm.quote_default_title', ['reference' => $lead->reference]);

        $proposal = [
            'type' => 'quote_draft',
            'label' => __('ai.crm.proposals.quote_draft', ['reference' => $lead->reference]),
            'payload' => [
                'lead_id' => $lead->getKey(),
                'title' => $title,
                'intro' => mb_substr(trim(strip_tags((string) ($args['intro'] ?? ''))), 0, 2000) ?: null,
                'items' => $items,
            ],
        ];

        $lines = [__('ai.crm.quote_proposal_heading', ['reference' => $lead->reference, 'title' => $title])];

        foreach ($items as $item) {
            $lines[] = '- '.$item['description'].' ('.rtrim(rtrim(number_format($item['quantity'], 2, ',', ''), '0'), ',').' '.$item['unit'].')';
        }

        $lines[] = __('ai.crm.quote_proposal_note');

        return new ToolResult(
            implode("\n", $lines),
            ['status' => 'proposal_recorded_awaiting_user_confirmation', 'items' => count($items), 'note' => 'Nothing was created. Tell the user to review the proposal and press "Creează draft". Prices must be filled in by staff.'],
            LeadData::pii($lead),
            $proposal,
        );
    }
}
