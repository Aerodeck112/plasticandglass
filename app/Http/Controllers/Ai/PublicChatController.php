<?php

namespace App\Http\Controllers\Ai;

use App\Enums\AiConversationStatus;
use App\Enums\AiMessageRole;
use App\Http\Controllers\Controller;
use App\Models\AiConversation;
use App\Services\Ai\AiSettings;
use App\Services\Ai\PublicChat\ConversationGate;
use App\Services\Ai\PublicChat\FormLinks;
use App\Services\Ai\PublicChat\HandoffService;
use App\Services\Ai\PublicChat\LeadCapture;
use App\Services\Ai\PublicChat\PhotoStore;
use App\Services\Ai\PublicChat\PublicAssistant;
use App\Support\Tokens;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * JSON endpoints of the public website chat. Every conversation endpoint requires the conversation uuid in the
 * path AND the secret session token in the `X-Chat-Token` header.
 */
class PublicChatController extends Controller
{
    public function __construct(
        protected AiSettings $settings,
        protected ConversationGate $gate,
        protected PublicAssistant $assistant,
        protected FormLinks $forms,
    ) {}

    public function config(): JsonResponse
    {
        if (! $this->widgetEnabled()) {
            return response()->json(['enabled' => false]);
        }

        return response()->json(['enabled' => true, 'challenge' => $this->gate->issueChallenge(), 'csrf' => csrf_token()] + $this->capabilities())
            ->header('Cache-Control', 'no-store, private');
    }

    public function start(Request $request): JsonResponse
    {
        if (! $this->widgetEnabled()) {
            return $this->error(__('ai.public.unavailable'), 403);
        }

        // Honeypot: real visitors never fill the hidden field. Bots get a generic refusal.
        if (trim((string) $request->input('website', '')) !== '') {
            return $this->error(__('ai.public.unavailable'), 422);
        }

        $challenge = $this->gate->checkChallenge($request->input('challenge'));

        if ($challenge === 'too_fast') {
            return $this->error(__('ai.public.too_fast'), 429);
        }

        if ($challenge !== 'ok') {
            return $this->error(__('ai.public.challenge_expired'), 419, ['challenge' => $this->gate->issueChallenge()]);
        }

        if ($this->limited('start:'.$this->ipKey($request), $this->settings->int('ai.public_starts_per_hour'), 3600)) {
            return $this->error(__('ai.public.rate_limited'), 429);
        }

        [$conversation, $token] = $this->gate->start($request->ip());

        return response()->json([
            'conversation' => $conversation->uuid,
            'token' => $token,
            'status' => $conversation->status->value,
        ] + $this->capabilities(), 201);
    }

    public function message(Request $request, string $uuid): JsonResponse
    {
        $conversation = $this->resolve($request, $uuid);

        if ($conversation instanceof JsonResponse) {
            return $conversation;
        }

        if ($conversation->status === AiConversationStatus::Closed) {
            return $this->error(__('ai.public.closed'), 409);
        }

        $validator = Validator::make($request->all(), [
            'text' => ['required', 'string', 'min:1', 'max:'.max(50, $this->settings->int('ai.public_max_input_chars'))],
        ], [], ['text' => __('ai.public.fields.text')]);

        if ($validator->fails()) {
            return $this->error($validator->errors()->first(), 422);
        }

        if ($this->limited('msg:'.$conversation->getKey(), $this->settings->int('ai.public_rate_per_minute'), 60)
            || $this->limited('msg-ip:'.$this->ipKey($request), $this->settings->int('ai.public_rate_per_hour'), 3600)) {
            return $this->error(__('ai.public.rate_limited'), 429);
        }

        $result = $this->assistant->handle($conversation, (string) $validator->validated()['text']);

        return $this->turnResponse($conversation, $result);
    }

    public function photo(Request $request, string $uuid, PhotoStore $photos): JsonResponse
    {
        $conversation = $this->resolve($request, $uuid);

        if ($conversation instanceof JsonResponse) {
            return $conversation;
        }

        if ($conversation->status === AiConversationStatus::Closed) {
            return $this->error(__('ai.public.closed'), 409);
        }

        if (! $this->assistant->photoAvailable()) {
            return $this->error(__('ai.public.photo_unavailable'), 403);
        }

        $validator = Validator::make($request->all(), [
            'photo' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:'.max(256, $this->settings->int('ai.photo_max_kb')),
            ],
            'note' => ['nullable', 'string', 'max:500'],
        ], [], ['photo' => __('ai.public.fields.photo'), 'note' => __('ai.public.fields.text')]);

        if ($validator->fails()) {
            return $this->error($validator->errors()->first(), 422);
        }

        if ($photos->count($conversation) >= max(1, $this->settings->int('ai.photo_max_per_conversation'))) {
            return $this->error(__('ai.public.photo_limit'), 429);
        }

        if ($this->limited('msg:'.$conversation->getKey(), $this->settings->int('ai.public_rate_per_minute'), 60)
            || $this->limited('msg-ip:'.$this->ipKey($request), $this->settings->int('ai.public_rate_per_hour'), 3600)) {
            return $this->error(__('ai.public.rate_limited'), 429);
        }

        try {
            [, $bytes] = $photos->store($conversation, $request->file('photo'));
        } catch (Throwable) {
            return $this->error(__('ai.public.photo_invalid'), 422);
        }

        $result = $this->assistant->handlePhoto($conversation, $bytes, $request->input('note'));

        return $this->turnResponse($conversation, $result);
    }

    public function poll(Request $request, string $uuid): JsonResponse
    {
        $conversation = $this->resolve($request, $uuid);

        if ($conversation instanceof JsonResponse) {
            return $conversation;
        }

        $after = max(0, (int) $request->query('after', 0));

        // Only assistant / operator messages: the visitor already has their own, and system/tool rows never leave the server.
        $messages = $conversation->messages()
            ->where('role', AiMessageRole::Assistant->value)
            ->where('id', '>', $after)
            ->limit(50)
            ->get();

        return response()->json([
            'status' => $conversation->status->value,
            'messages' => $messages->map(fn ($message) => $this->assistant->present($message))->values(),
        ]);
    }

    public function handoff(Request $request, string $uuid, HandoffService $handoff): JsonResponse
    {
        $conversation = $this->resolve($request, $uuid);

        if ($conversation instanceof JsonResponse) {
            return $conversation;
        }

        if ($conversation->status === AiConversationStatus::Closed) {
            return $this->error(__('ai.public.closed'), 409);
        }

        if ($this->limited('handoff:'.$conversation->getKey(), 3, 3600)) {
            return $this->error(__('ai.public.rate_limited'), 429);
        }

        $handoff->request($conversation);

        return response()->json([
            'status' => $conversation->refresh()->status->value,
            'message' => __('ai.public.handoff_requested'),
            'action' => ['type' => $conversation->lead_id ? 'none' : 'collect_contact'],
        ]);
    }

    /**
     * The ONLY way a chat becomes a CRM lead: explicit submit of visitor-typed fields + accepted processing notice.
     */
    public function contact(Request $request, string $uuid, LeadCapture $leads): JsonResponse
    {
        $conversation = $this->resolve($request, $uuid);

        if ($conversation instanceof JsonResponse) {
            return $conversation;
        }

        if (trim((string) $request->input('website', '')) !== '') {
            return $this->error(__('ai.public.unavailable'), 422);
        }

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['nullable', 'required_without:phone', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'required_without:email', 'string', 'min:6', 'max:32', 'regex:/^[0-9+().\/\s-]+$/'],
            'message' => ['nullable', 'string', 'max:2000'],
            'type' => ['nullable', Rule::in(['contact', 'quote'])],
            'consent' => ['accepted'],
        ], [
            'consent.accepted' => __('ai.public.consent_required'),
            'email.required_without' => __('ai.public.contact_required'),
            'phone.required_without' => __('ai.public.contact_required'),
        ], [
            'name' => __('ai.public.fields.name'),
            'email' => __('ai.public.fields.email'),
            'phone' => __('ai.public.fields.phone'),
            'message' => __('ai.public.fields.message'),
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        if ($this->limited('contact:'.$this->ipKey($request), 5, 3600)) {
            return $this->error(__('ai.public.rate_limited'), 429);
        }

        $lead = $leads->create($conversation, $validator->validated(), $request->ip(), $request->userAgent());

        return response()->json([
            'reference' => $lead->reference,
            'message' => __('ai.public.contact_saved', ['reference' => $lead->reference]),
        ], 201);
    }

    /**
     * @return AiConversation|JsonResponse
     */
    protected function resolve(Request $request, string $uuid)
    {
        if (! $this->widgetEnabled()) {
            return $this->error(__('ai.public.unavailable'), 403);
        }

        // Unknown uuid and wrong token produce the same answer.
        return $this->gate->find($uuid, $request->header('X-Chat-Token'))
            ?? $this->error(__('ai.public.not_found'), 404);
    }

    /**
     * @param  array{message: mixed, action: array<string, mixed>, mode: string}  $result
     */
    protected function turnResponse(AiConversation $conversation, array $result): JsonResponse
    {
        return response()->json([
            'status' => $conversation->refresh()->status->value,
            'mode' => $result['mode'],
            'messages' => $result['message'] ? [$this->assistant->present($result['message'])] : [],
            'action' => $result['action'],
            'remaining' => max(0, $this->assistant->messageCap() - $this->assistant->userMessageCount($conversation)),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function capabilities(): array
    {
        $ai = $this->assistant->aiAvailable();

        return [
            'ai' => $ai,
            'photo' => $this->assistant->photoAvailable(),
            'greeting' => $ai ? __('ai.public.greeting_ai') : __('ai.public.greeting_guided'),
            'forms' => $this->forms->all(),
            'max_chars' => max(50, $this->settings->int('ai.public_max_input_chars')),
            'photo_max_kb' => max(256, $this->settings->int('ai.photo_max_kb')),
        ];
    }

    protected function widgetEnabled(): bool
    {
        return $this->settings->bool('ai.widget_enabled');
    }

    protected function limited(string $key, int $max, int $decaySeconds): bool
    {
        $key = 'ai-chat:'.$key;

        if (RateLimiter::tooManyAttempts($key, max(1, $max))) {
            return true;
        }

        RateLimiter::hit($key, $decaySeconds);

        return false;
    }

    protected function ipKey(Request $request): string
    {
        return (string) (Tokens::fingerprint($request->ip()) ?? 'unknown');
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    protected function error(string $message, int $status, array $extra = []): JsonResponse
    {
        return response()->json(['message' => $message] + $extra, $status);
    }
}
