<?php

namespace App\Filament\Pages\Ai;

use App\Enums\AiMessageRole;
use App\Models\AiConversation;
use App\Services\Ai\Crm\CrmAssistant;
use App\Services\Ai\Crm\ProposalExecutor;
use App\Services\Ai\Crm\ToolRegistry;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Auth\Access\AuthorizationException;
use Throwable;
use UnitEnum;

/**
 * Asistent CRM: chat + quick actions over read-only, permission-scoped tools. Every write is a proposal that the
 * user has to confirm with "Creează draft"; nothing is sent or published from here.
 */
class CrmAssistantPage extends Page
{
    protected static ?string $slug = 'ai/asistent-crm';

    protected static string|UnitEnum|null $navigationGroup = 'Asistent AI';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-sparkles';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Asistent CRM';

    protected static ?string $title = 'Asistent CRM';

    protected string $view = 'filament.ai.assistant';

    public ?int $conversationId = null;

    public string $prompt = '';

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user !== null && $user->can('ai_assistant.view');
    }

    public function send(CrmAssistant $assistant): void
    {
        abort_unless(static::canAccess(), 403);

        $this->validate(
            ['prompt' => ['required', 'string', 'max:'.CrmAssistant::MAX_INPUT_CHARS]],
            ['prompt.required' => 'Scrieți o întrebare sau alegeți o acțiune rapidă.'],
            ['prompt' => 'mesaj'],
        );

        $conversation = $this->conversation($assistant);
        $assistant->ask(Filament::auth()->user(), $conversation, $this->prompt);

        $this->prompt = '';
    }

    public function quick(string $tool, CrmAssistant $assistant): void
    {
        abort_unless(static::canAccess(), 403);

        $assistant->quick(Filament::auth()->user(), $this->conversation($assistant), $tool);
    }

    /**
     * The human confirmation step for a proposed write.
     */
    public function confirmProposal(string $proposalId, ProposalExecutor $executor, CrmAssistant $assistant): void
    {
        abort_unless(static::canAccess(), 403);

        try {
            $result = $executor->confirm(Filament::auth()->user(), $this->conversation($assistant), $proposalId);

            Notification::make()
                ->title('Ciornă creată')
                ->body($result['label'].' – verificați și completați înainte de a o folosi.')
                ->success()
                ->send();
        } catch (AuthorizationException $e) {
            Notification::make()->title($e->getMessage() ?: __('ai.crm.tool_forbidden'))->danger()->send();
        } catch (Throwable $e) {
            if (! $e instanceof \RuntimeException) {
                report($e);
            }

            Notification::make()
                ->title($e instanceof \RuntimeException ? $e->getMessage() : 'Ciorna nu a putut fi creată.')
                ->danger()
                ->send();
        }
    }

    public function dismissProposal(string $proposalId, ProposalExecutor $executor, CrmAssistant $assistant): void
    {
        abort_unless(static::canAccess(), 403);

        try {
            $executor->dismiss(Filament::auth()->user(), $this->conversation($assistant), $proposalId);
        } catch (Throwable) {
            // nothing to dismiss
        }
    }

    public function newConversation(): void
    {
        $this->conversationId = null;
        $this->prompt = '';
    }

    protected function conversation(CrmAssistant $assistant): AiConversation
    {
        $conversation = $assistant->conversationFor(Filament::auth()->user(), $this->conversationId);
        $this->conversationId = (int) $conversation->getKey();

        return $conversation;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $user = Filament::auth()->user();
        $assistant = app(CrmAssistant::class);
        $messages = collect();

        if ($this->conversationId !== null) {
            $conversation = $assistant->conversationFor($user, $this->conversationId);

            // conversationFor() only returns the user's own conversation; a foreign id yields a new, empty one.
            if ((int) $conversation->getKey() === $this->conversationId) {
                $messages = $conversation->messages()
                    ->whereIn('role', [AiMessageRole::User->value, AiMessageRole::Assistant->value])
                    ->get();
            }
        }

        $quick = [];

        foreach (app(ToolRegistry::class)->for($user) as $tool) {
            if ($tool->quick()) {
                $quick[$tool->name()] = $tool->label();
            }
        }

        return [
            'available' => $assistant->available(),
            'messages' => $messages,
            'quickActions' => $quick,
            'linkFor' => fn (array $proposal): ?string => $this->recordUrl($proposal),
        ];
    }

    /**
     * Admin URL of a record created from a confirmed proposal, when its resource exists and the user may open it.
     *
     * @param  array<string, mixed>  $proposal
     */
    protected function recordUrl(array $proposal): ?string
    {
        $resources = [
            'quote_draft' => ['App\\Filament\\Resources\\Crm\\Quotes\\QuoteResource', 'quotes.view'],
            'blog_post_draft' => ['App\\Filament\\Resources\\Cms\\PostResource', 'blog.view'],
            'email_campaign_draft' => ['App\\Filament\\Resources\\Growth\\EmailCampaignResource', 'email_marketing.view'],
        ];

        [$resource, $permission] = $resources[$proposal['type'] ?? ''] ?? [null, null];

        if ($resource === null || empty($proposal['record_id']) || ! class_exists($resource) || ! Filament::auth()->user()?->can($permission)) {
            return null;
        }

        try {
            return $resource::getUrl('edit', ['record' => $proposal['record_id']]);
        } catch (Throwable) {
            return null;
        }
    }
}
