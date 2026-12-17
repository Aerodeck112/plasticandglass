<?php

namespace App\Services\Ai\Crm\Tools;

use App\Models\User;
use App\Services\Ai\Crm\ToolResult;

/**
 * Prepares – but does NOT create – a blog article. On confirmation it is stored as a draft flagged ai_generated.
 */
class ProposeBlogPostTool extends Tool
{
    public function name(): string
    {
        return 'propose_blog_post';
    }

    public function description(): string
    {
        return 'Propose a blog article in Romanian (title, excerpt, body as plain text with blank lines between paragraphs and lines starting with "## " for sub-headings, meta title ≤ 60 chars, meta description ≤ 160 chars). Nothing is published or created: the user must confirm and the article is saved as a draft for human review. Do not invent prices, statistics, guarantees or facts about the company.';
    }

    public function label(): string
    {
        return __('ai.crm.tools.propose_blog_post');
    }

    public function schema(): array
    {
        return $this->objectSchema([
            'title' => ['type' => 'string'],
            'excerpt' => ['type' => 'string'],
            'body' => ['type' => 'string'],
            'meta_title' => ['type' => 'string'],
            'meta_description' => ['type' => 'string'],
        ], ['title', 'body']);
    }

    public function permissions(): array
    {
        return ['blog.create'];
    }

    protected function handle(User $user, array $args): ToolResult
    {
        $clean = fn (string $key, int $max): string => mb_substr(trim(strip_tags((string) ($args[$key] ?? ''))), 0, $max);

        $title = $clean('title', 255);
        $body = $clean('body', 30000);

        if ($title === '' || $body === '') {
            return ToolResult::error(__('ai.crm.proposal_empty'));
        }

        $proposal = [
            'type' => 'blog_post_draft',
            'label' => __('ai.crm.proposals.blog_post_draft', ['title' => $title]),
            'payload' => [
                'title' => $title,
                'excerpt' => $clean('excerpt', 500) ?: null,
                'body' => $body,
                'meta_title' => $clean('meta_title', 70) ?: null,
                'meta_description' => $clean('meta_description', 170) ?: null,
            ],
        ];

        return new ToolResult(
            __('ai.crm.post_proposal_heading', ['title' => $title])."\n\n".mb_substr($body, 0, 1200).(mb_strlen($body) > 1200 ? '…' : '')."\n\n".__('ai.crm.post_proposal_note'),
            ['status' => 'proposal_recorded_awaiting_user_confirmation', 'note' => 'Nothing was created. Tell the user to review and press "Creează draft"; the article stays a draft until a human reviews and publishes it.'],
            [],
            $proposal,
        );
    }
}
