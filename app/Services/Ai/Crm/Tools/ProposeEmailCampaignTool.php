<?php

namespace App\Services\Ai\Crm\Tools;

use App\Models\User;
use App\Services\Ai\Crm\ToolResult;

/**
 * Prepares – but does NOT create – a draft e-mail campaign. Creation needs the user's confirmation and the campaign
 * stays a draft: approving and sending remain separate, explicit steps of the e-mail marketing module.
 */
class ProposeEmailCampaignTool extends Tool
{
    public function name(): string
    {
        return 'propose_email_campaign';
    }

    public function description(): string
    {
        return 'Propose an e-mail campaign (name, subject, preheader, plain-text body in Romanian). Nothing is created or sent: the user must confirm, and the campaign is saved only as a draft that still needs approval. Do not invent prices, discounts, guarantees or company facts.';
    }

    public function label(): string
    {
        return __('ai.crm.tools.propose_email_campaign');
    }

    public function schema(): array
    {
        return $this->objectSchema([
            'name' => ['type' => 'string', 'description' => 'Internal campaign name'],
            'subject' => ['type' => 'string'],
            'preheader' => ['type' => 'string'],
            'body' => ['type' => 'string', 'description' => 'Plain text, paragraphs separated by blank lines'],
        ], ['name', 'subject', 'body']);
    }

    public function permissions(): array
    {
        return ['email_marketing.create'];
    }

    protected function handle(User $user, array $args): ToolResult
    {
        $clean = fn (string $key, int $max): string => mb_substr(trim(strip_tags((string) ($args[$key] ?? ''))), 0, $max);

        $subject = $clean('subject', 255);
        $body = $clean('body', 8000);

        if ($subject === '' || $body === '') {
            return ToolResult::error(__('ai.crm.proposal_empty'));
        }

        $name = $clean('name', 255) ?: $subject;

        $proposal = [
            'type' => 'email_campaign_draft',
            'label' => __('ai.crm.proposals.email_campaign_draft', ['name' => $name]),
            'payload' => ['name' => $name, 'subject' => $subject, 'preheader' => $clean('preheader', 255) ?: null, 'body' => $body],
        ];

        return new ToolResult(
            __('ai.crm.campaign_proposal_heading', ['name' => $name, 'subject' => $subject])."\n\n".$body."\n\n".__('ai.crm.campaign_proposal_note'),
            ['status' => 'proposal_recorded_awaiting_user_confirmation', 'note' => 'Nothing was created or sent. Tell the user to review and press "Creează draft"; the campaign will still need approval before sending.'],
            [],
            $proposal,
        );
    }
}
