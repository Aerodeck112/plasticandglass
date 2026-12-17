<?php

namespace App\Services\Ai\PublicChat;

use App\Enums\AiConversationStatus;
use App\Enums\AiMessageRole;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Human handoff: visitor request → operators are notified → an operator takes over, replies and closes.
 */
class HandoffService
{
    public function request(AiConversation $conversation): void
    {
        if (in_array($conversation->status, [AiConversationStatus::HandoffRequested, AiConversationStatus::HandedOff], true)) {
            return;
        }

        $conversation->update([
            'status' => AiConversationStatus::HandoffRequested,
            'handoff_at' => now(),
        ]);

        $this->notifyOperators($conversation);
    }

    public function assign(AiConversation $conversation, User $operator): void
    {
        $conversation->update([
            'assigned_to' => $operator->getKey(),
            'status' => AiConversationStatus::HandedOff,
            'handoff_at' => $conversation->handoff_at ?? now(),
        ]);

        audit('ai_conversation.assigned', $conversation, ['operator_id' => $operator->getKey()]);
    }

    public function reply(AiConversation $conversation, User $operator, string $text): AiMessage
    {
        if ($conversation->status !== AiConversationStatus::HandedOff || (int) $conversation->assigned_to !== (int) $operator->getKey()) {
            $this->assign($conversation, $operator);
        }

        return $conversation->messages()->create([
            'role' => AiMessageRole::Assistant,
            'content' => trim($text),
            'meta' => ['operator' => true, 'operator_id' => $operator->getKey()],
        ]);
    }

    public function close(AiConversation $conversation, ?User $by = null): void
    {
        $conversation->update(['status' => AiConversationStatus::Closed]);

        audit('ai_conversation.closed', $conversation, ['by' => $by?->getKey()]);
    }

    /**
     * Configured recipients (settings `ai.handoff_recipients`, user ids); when none are configured, every active user
     * allowed to handle conversations (ai_assistant.update).
     *
     * @return Collection<int, User>
     */
    public function recipients(): Collection
    {
        $ids = array_filter(array_map('intval', (array) settings('ai.handoff_recipients', [])));

        $query = User::query()->where('is_active', true);

        if ($ids !== []) {
            return $query->whereIn('id', $ids)->get();
        }

        return $query->get()->filter(fn (User $user): bool => $user->can('ai_assistant.update'))->values();
    }

    protected function notifyOperators(AiConversation $conversation): void
    {
        try {
            $recipients = $this->recipients();

            if ($recipients->isEmpty()) {
                return;
            }

            Notification::make()
                ->title(__('ai.handoff.notification_title'))
                ->body(__('ai.handoff.notification_body', ['id' => $conversation->getKey()]))
                ->icon('heroicon-o-chat-bubble-left-right')
                ->warning()
                ->sendToDatabase($recipients);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
