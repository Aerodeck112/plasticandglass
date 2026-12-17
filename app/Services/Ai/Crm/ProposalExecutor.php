<?php

namespace App\Services\Ai\Crm;

use App\Enums\AiChannel;
use App\Enums\EmailCampaignStatus;
use App\Enums\PostStatus;
use App\Enums\QuoteStatus;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\EmailCampaign;
use App\Models\Lead;
use App\Models\Post;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The human confirmation step: turns a pending proposal (stored server-side with the assistant message) into a DRAFT
 * record – only when the user who owns the conversation clicks "Creează draft", and only with that user's permissions.
 * Nothing is ever sent or published from here.
 */
class ProposalExecutor
{
    public const PERMISSIONS = [
        'quote_draft' => ['quotes.create', 'leads.view'],
        'email_campaign_draft' => ['email_marketing.create'],
        'blog_post_draft' => ['blog.create'],
    ];

    /**
     * @return array{type: string, label: string, record: Model}
     */
    public function confirm(User $user, AiConversation $conversation, string $proposalId): array
    {
        [$message, $index, $proposal] = $this->locate($user, $conversation, $proposalId);

        if (($proposal['status'] ?? 'pending') !== 'pending') {
            throw new RuntimeException(__('ai.crm.proposal_already_handled'));
        }

        foreach (self::PERMISSIONS[$proposal['type']] ?? ['__unknown__'] as $permission) {
            if (! $user->can($permission)) {
                throw new AuthorizationException(__('ai.crm.tool_forbidden'));
            }
        }

        $payload = (array) $proposal['payload'];

        $record = DB::transaction(fn () => match ($proposal['type']) {
            'quote_draft' => $this->createQuote($user, $payload),
            'email_campaign_draft' => $this->createCampaign($user, $payload),
            'blog_post_draft' => $this->createPost($user, $payload),
        });

        $this->mark($message, $index, 'confirmed', ['record_type' => $record->getMorphClass(), 'record_id' => $record->getKey()]);

        audit('ai_assistant.proposal_confirmed', $record, ['type' => $proposal['type'], 'conversation_id' => $conversation->getKey()]);

        return ['type' => $proposal['type'], 'label' => (string) ($proposal['label'] ?? ''), 'record' => $record];
    }

    public function dismiss(User $user, AiConversation $conversation, string $proposalId): void
    {
        [$message, $index, $proposal] = $this->locate($user, $conversation, $proposalId);

        if (($proposal['status'] ?? 'pending') === 'pending') {
            $this->mark($message, $index, 'dismissed');
        }
    }

    /**
     * @return array{0: AiMessage, 1: int, 2: array<string, mixed>}
     */
    protected function locate(User $user, AiConversation $conversation, string $proposalId): array
    {
        // Proposals can only be confirmed by the owner of the (admin) conversation they were made in.
        if ($conversation->channel !== AiChannel::Admin || (int) $conversation->user_id !== (int) $user->getKey()) {
            throw new AuthorizationException(__('ai.crm.tool_forbidden'));
        }

        foreach ($conversation->messages()->get() as $message) {
            foreach ((array) ($message->meta['proposals'] ?? []) as $index => $proposal) {
                if (hash_equals((string) ($proposal['id'] ?? ''), $proposalId)) {
                    return [$message, (int) $index, $proposal];
                }
            }
        }

        throw new RuntimeException(__('ai.crm.proposal_not_found'));
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    protected function mark(AiMessage $message, int $index, string $status, array $extra = []): void
    {
        $meta = (array) $message->meta;
        $meta['proposals'][$index] = array_merge($meta['proposals'][$index], ['status' => $status], $extra);
        $message->update(['meta' => $meta]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function createQuote(User $user, array $payload): Quote
    {
        $lead = Lead::query()->findOrFail((int) $payload['lead_id']);

        $quote = Quote::query()->create([
            'lead_id' => $lead->getKey(),
            'customer_id' => $lead->customer_id,
            'vehicle_id' => $lead->vehicle_id,
            'status' => QuoteStatus::Draft,
            'title' => (string) $payload['title'],
            'intro' => $payload['intro'] ?? null,
            'created_by' => $user->getKey(),
        ]);

        foreach (array_values((array) $payload['items']) as $order => $item) {
            // Prices are never taken from the model: staff fill them in on the draft.
            $quote->items()->create([
                'type' => $item['type'],
                'description' => $item['description'],
                'quantity' => $item['quantity'],
                'unit' => $item['unit'],
                'unit_price' => 0,
                'sort_order' => $order,
            ]);
        }

        $quote->recalculate();

        return $quote;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function createCampaign(User $user, array $payload): EmailCampaign
    {
        $body = (string) $payload['body'];

        return EmailCampaign::query()->create([
            'name' => (string) $payload['name'],
            'subject' => (string) $payload['subject'],
            'preheader' => $payload['preheader'] ?? null,
            'text' => $body,
            'html' => $this->paragraphs($body),
            'status' => EmailCampaignStatus::Draft,
            'created_by' => $user->getKey(),
            'ai_generated' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function createPost(User $user, array $payload): Post
    {
        $base = Str::slug((string) $payload['title']) ?: 'articol';
        $slug = $base;

        for ($i = 2; Post::query()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return Post::query()->create([
            'slug' => $slug,
            'title' => (string) $payload['title'],
            'excerpt' => $payload['excerpt'] ?? null,
            'body' => $this->paragraphs((string) $payload['body'], headings: true),
            'status' => PostStatus::Draft,
            'ai_generated' => true,
            'author_id' => $user->getKey(),
            'meta_title' => $payload['meta_title'] ?? null,
            'meta_description' => $payload['meta_description'] ?? null,
        ]);
    }

    /**
     * Plain text → escaped HTML paragraphs (model output never reaches the database as raw HTML).
     */
    protected function paragraphs(string $text, bool $headings = false): string
    {
        $html = [];

        foreach (preg_split('/\n\s*\n/', trim($text)) ?: [] as $block) {
            $block = trim($block);

            if ($block === '') {
                continue;
            }

            if ($headings && str_starts_with($block, '## ')) {
                [$heading, $rest] = array_pad(explode("\n", $block, 2), 2, '');
                $html[] = '<h2>'.e(trim(substr($heading, 3))).'</h2>';
                $block = trim($rest);

                if ($block === '') {
                    continue;
                }
            }

            $html[] = '<p>'.nl2br(e($block), false).'</p>';
        }

        return implode("\n", $html);
    }
}
