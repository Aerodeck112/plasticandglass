<?php

namespace App\Services\Ai\PublicChat;

use App\Enums\AiConversationStatus;
use App\Enums\AiMessageRole;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Services\Ai\AiFeature;
use App\Services\Ai\AiManager;
use App\Services\Ai\Knowledge\KnowledgeRetriever;
use App\Services\Ai\Knowledge\TextNormalizer;

/**
 * Orchestrates one visitor turn of the website chat.
 *
 * With AI available: retrieval → model call (no tools, structured output) → validation → policy guard → sanitised reply.
 * Without AI (not configured, switched off, over budget, provider down): a guided answer straight from the knowledge
 * base plus the "leave your details" form – the widget keeps working with zero paid services.
 *
 * The model never receives CRM data, visitor contact details, IP addresses or identifiers.
 */
class PublicAssistant
{
    public const HISTORY_TURNS = 8;

    public function __construct(
        protected AiManager $ai,
        protected KnowledgeRetriever $retriever,
        protected PromptBuilder $prompts,
        protected OutputGuard $guard,
        protected FormLinks $forms,
        protected TextNormalizer $normalizer,
    ) {}

    public function aiAvailable(): bool
    {
        return $this->ai->isAvailable(AiFeature::PUBLIC_ASSISTANT);
    }

    public function photoAvailable(): bool
    {
        return $this->aiAvailable() && $this->ai->isAvailable(AiFeature::PHOTO_ANALYSIS);
    }

    public function messageCap(): int
    {
        return max(1, (int) $this->ai->settings()->get('ai.conversation_message_cap'));
    }

    public function userMessageCount(AiConversation $conversation): int
    {
        return $conversation->messages()->where('role', AiMessageRole::User->value)->count();
    }

    /**
     * Handle a visitor message. Returns the stored assistant message (null when an operator is in charge and
     * the assistant stays silent) and the validated next-step action.
     *
     * @return array{message: ?AiMessage, action: array<string, mixed>, mode: string}
     */
    public function handle(AiConversation $conversation, string $text): array
    {
        $text = $this->guard->plain($text);

        $conversation->messages()->create(['role' => AiMessageRole::User, 'content' => $text]);

        // An operator has been asked for / is in charge: the assistant no longer answers.
        if (in_array($conversation->status, [AiConversationStatus::HandoffRequested, AiConversationStatus::HandedOff], true)) {
            return ['message' => null, 'action' => $this->action('none'), 'mode' => 'operator'];
        }

        if ($this->userMessageCount($conversation) > $this->messageCap()) {
            return $this->respond($conversation, __('ai.public.cap_reached'), 'collect_contact', null, 'cap', ['cap' => true]);
        }

        $chunks = $this->retriever->search($text);

        if (! $this->aiAvailable()) {
            return $this->degraded($conversation, $text, $chunks);
        }

        $forms = $this->forms->all();
        $formKeys = array_keys($forms);

        // Contact details the visitor typed are masked before they leave the server and restored in the reply.
        // Company data and the knowledge base are public, approved content and are sent as they are.
        $pseudonymizer = $this->ai->newPseudonymizer();
        $mask = fn (string $value): string => $pseudonymizer ? $pseudonymizer->pseudonymize($value) : $value;

        $result = $this->ai->generate(
            AiFeature::PUBLIC_ASSISTANT,
            $this->prompts->system(),
            $this->prompts->userTurn($mask($text), $chunks, $forms),
            [
                'user_id' => null,
                'channel' => 'public',
                'history' => $this->history($conversation, $mask),
                'json_schema' => ReplySchema::jsonSchema($formKeys),
                'pseudonymize' => false,
            ],
        );

        if (! $result->ok) {
            // Budget, outage, refusal …: fall back to the local guided answer instead of an error.
            return $this->degraded($conversation, $text, $chunks, ['ai_error' => $result->errorCode]);
        }

        $parsed = ReplySchema::parse($result->text, $formKeys);

        if ($parsed !== null && $pseudonymizer) {
            $parsed['reply'] = $pseudonymizer->restore($parsed['reply']);
        }

        if ($parsed === null) {
            return $this->respond($conversation, __('ai.public.fallback_generic'), 'offer_handoff', null, 'ai', [
                'invalid_output' => true,
            ], $result->tokensIn, $result->tokensOut, flagged: true);
        }

        $violations = $this->guard->violations($parsed['reply'], $this->prompts->contextText($chunks));

        if ($violations !== []) {
            return $this->respond($conversation, __('ai.public.fallback_policy'), 'collect_contact', null, 'ai', [
                'policy_violations' => $violations,
            ], $result->tokensIn, $result->tokensOut, flagged: true);
        }

        return $this->respond($conversation, $parsed['reply'], $parsed['action'], $parsed['form_key'], 'ai', [], $result->tokensIn, $result->tokensOut);
    }

    /**
     * Orientative photo analysis. The fixed disclaimer is appended in code to every answer, whatever the model said.
     *
     * @return array{message: ?AiMessage, action: array<string, mixed>, mode: string}
     */
    public function handlePhoto(AiConversation $conversation, string $jpegBytes, ?string $note = null): array
    {
        $note = $this->guard->plain((string) $note);

        $conversation->messages()->create([
            'role' => AiMessageRole::User,
            'content' => trim(__('ai.public.photo_sent').($note !== '' ? "\n".$note : '')),
            'meta' => ['photo' => true],
        ]);

        $disclaimer = __('ai.public.photo_disclaimer');

        if (in_array($conversation->status, [AiConversationStatus::HandoffRequested, AiConversationStatus::HandedOff], true)) {
            return ['message' => null, 'action' => $this->action('none'), 'mode' => 'operator'];
        }

        $forms = $this->forms->all();
        $formKeys = array_keys($forms);
        $chunks = $note !== '' ? $this->retriever->search($note, 3) : [];
        $pseudonymizer = $this->ai->newPseudonymizer();

        $result = $this->ai->generate(
            AiFeature::PHOTO_ANALYSIS,
            $this->prompts->system(photo: true),
            $this->prompts->userTurn($note !== '' ? ($pseudonymizer ? $pseudonymizer->pseudonymize($note) : $note) : '(photo attached, no text)', $chunks, $forms),
            [
                'user_id' => null,
                'channel' => 'public',
                'pseudonymize' => false,
                'images' => [['media_type' => 'image/jpeg', 'data' => base64_encode($jpegBytes)]],
                'json_schema' => ReplySchema::jsonSchema($formKeys),
            ],
        );

        $parsed = $result->ok ? ReplySchema::parse($result->text, $formKeys) : null;

        if ($parsed !== null && $pseudonymizer) {
            $parsed['reply'] = $pseudonymizer->restore($parsed['reply']);
        }

        $meta = ['photo' => true];
        $flagged = false;

        if ($parsed === null) {
            $reply = __('ai.public.photo_fallback');
            $action = 'collect_contact';
            $formKey = null;
            $meta += $result->ok ? ['invalid_output' => true] : ['ai_error' => $result->errorCode];
            $flagged = $result->ok;
        } else {
            $violations = $this->guard->violations($parsed['reply'], $this->prompts->contextText($chunks));

            if ($violations !== []) {
                $reply = __('ai.public.photo_fallback');
                $action = 'collect_contact';
                $formKey = null;
                $meta['policy_violations'] = $violations;
                $flagged = true;
            } else {
                $reply = $parsed['reply'];
                $action = $parsed['action'] === 'none' ? 'collect_contact' : $parsed['action'];
                $formKey = $parsed['form_key'];
            }
        }

        return $this->respond(
            $conversation,
            rtrim($reply)."\n\n".$disclaimer,
            $action,
            $formKey,
            'ai',
            $meta,
            $result->tokensIn,
            $result->tokensOut,
            $flagged,
        );
    }

    /**
     * No-AI answer: best matching knowledge entry, or an invitation to leave contact details.
     *
     * @param  array<int, array{title: string, text: string}>  $chunks
     * @param  array<string, mixed>  $meta
     * @return array{message: ?AiMessage, action: array<string, mixed>, mode: string}
     */
    protected function degraded(AiConversation $conversation, string $text, array $chunks, array $meta = []): array
    {
        $formKey = $this->detectIntent($text);

        if ($chunks === []) {
            return $this->respond(
                $conversation,
                __('ai.public.degraded_no_match'),
                $formKey ? 'show_form' : 'collect_contact',
                $formKey,
                'guided',
                $meta,
            );
        }

        $top = $chunks[0];
        $excerpt = mb_strlen($top['text']) > 700 ? rtrim(mb_substr($top['text'], 0, 700)).'…' : $top['text'];
        $reply = $top['title']."\n\n".$excerpt;

        $related = array_values(array_unique(array_filter(
            array_map(fn (array $c): string => $c['title'], array_slice($chunks, 1, 3)),
            fn (string $title): bool => $title !== $top['title'],
        )));

        if ($related !== []) {
            $reply .= "\n\n".__('ai.public.degraded_related')."\n- ".implode("\n- ", $related);
        }

        $reply .= "\n\n".__('ai.public.degraded_footer');

        return $this->respond($conversation, $reply, $formKey ? 'show_form' : 'collect_contact', $formKey, 'guided', $meta);
    }

    /**
     * Keyword intent for the guided (no-AI) mode → a configured form key or null.
     */
    public function detectIntent(string $text): ?string
    {
        $folded = $this->normalizer->fold($text);

        $intents = [
            'claim' => ['dauna', 'daune', 'asigurar', 'casco', 'rca', 'dosar', 'constatare'],
            'appointment' => ['programare', 'programez', 'programa', 'rezerv'],
            'quote' => ['oferta', 'pret', 'cost', 'costa', 'deviz', 'tarif', 'estimare'],
            'contact' => ['contact', 'telefon', 'adresa', 'email', 'suna'],
        ];

        $available = $this->forms->all();

        foreach ($intents as $key => $needles) {
            foreach ($needles as $needle) {
                if (str_contains($folded, $needle) && isset($available[$key])) {
                    return $key;
                }
            }
        }

        return null;
    }

    /**
     * Allow-listed action payload for the widget.
     *
     * @return array<string, mixed>
     */
    public function action(string $type, ?string $formKey = null): array
    {
        if (! in_array($type, ReplySchema::ACTIONS, true)) {
            $type = 'none';
        }

        if ($type === 'show_form') {
            $form = $this->forms->get($formKey);

            if ($form === null) {
                return ['type' => 'none'];
            }

            return ['type' => 'show_form', 'form_key' => $formKey, 'url' => $form['url'], 'label' => $form['label']];
        }

        return ['type' => $type];
    }

    /**
     * Message payload for the widget (plain-text segments + allow-listed links).
     *
     * @return array<string, mixed>
     */
    public function present(AiMessage $message): array
    {
        $operator = (bool) ($message->meta['operator'] ?? false);

        return [
            'id' => $message->getKey(),
            'role' => $message->role === AiMessageRole::User ? 'user' : ($operator ? 'operator' : 'assistant'),
            'segments' => $this->guard->segments((string) $message->content),
            'at' => $message->created_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array{message: AiMessage, action: array<string, mixed>, mode: string}
     */
    protected function respond(
        AiConversation $conversation,
        string $reply,
        string $action,
        ?string $formKey,
        string $mode,
        array $meta = [],
        int $tokensIn = 0,
        int $tokensOut = 0,
        bool $flagged = false,
    ): array {
        $payload = $this->action($action, $formKey);

        $message = $conversation->messages()->create([
            'role' => AiMessageRole::Assistant,
            'content' => $this->guard->clean($reply),
            'tokens_in' => $tokensIn ?: null,
            'tokens_out' => $tokensOut ?: null,
            'flagged' => $flagged,
            'meta' => $meta + ['mode' => $mode, 'action' => $payload['type']],
        ]);

        return ['message' => $message, 'action' => $payload, 'mode' => $mode];
    }

    /**
     * Previous turns (without the message just stored), visitor text wrapped as data.
     *
     * @param  (\Closure(string): string)|null  $mask
     * @return array<int, array{role: string, content: string}>
     */
    protected function history(AiConversation $conversation, ?\Closure $mask = null): array
    {
        $mask ??= fn (string $value): string => $value;

        $messages = $conversation->messages()
            ->whereIn('role', [AiMessageRole::User->value, AiMessageRole::Assistant->value])
            ->reorder('id', 'desc')
            ->limit(self::HISTORY_TURNS * 2 + 1)
            ->get()
            ->reverse()
            ->values();

        $messages->pop(); // the current visitor message is sent separately, with its context

        $history = [];

        foreach ($messages as $message) {
            if ($message->role === AiMessageRole::User) {
                $history[] = ['role' => 'user', 'content' => $this->prompts->wrapUserMessage($mask((string) $message->content))];
            } else {
                $history[] = ['role' => 'assistant', 'content' => json_encode([
                    'reply' => $mask((string) $message->content),
                    'suggested_action' => 'none',
                    'form_key' => null,
                ], JSON_UNESCAPED_UNICODE)];
            }
        }

        // The provider requires the first turn to be a user turn.
        while ($history !== [] && $history[0]['role'] !== 'user') {
            array_shift($history);
        }

        return $history;
    }
}
