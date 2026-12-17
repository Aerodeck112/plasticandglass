<?php

namespace App\Services\Ai;

use App\Models\AiUsageLog;
use App\Services\Ai\Privacy\Pseudonymizer;
use App\Services\Ai\Providers\AiProviderInterface;
use App\Services\Ai\Providers\AnthropicProvider;
use App\Services\Ai\Providers\ChatRequest;
use App\Services\Ai\Providers\OpenAiCompatibleProvider;
use App\Services\Ai\Providers\ProviderException;
use App\Services\Ai\Providers\ProviderResponse;
use App\Services\Ai\Usage\BudgetGuard;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Entry point for every AI call in the application (resolve from the container; bound as singleton).
 *
 * Contract for other modules:
 *   isConfigured(): bool
 *   generate(string $feature, string $system, string $user, array $options = []): AiResult   (ok, text, error)
 *
 * The manager enforces the master switch, per-feature flags and budgets (fail closed), logs every call in
 * `ai_usage_logs` (tokens + estimated cost, never prompt content) and never leaks the API key in errors.
 *
 * generate() options (all optional):
 *   user_id      int|null  admin user the call is accounted to (default: the authenticated user; none for public features)
 *   channel      'public'|'admin'  selects the model (default derived from the feature)
 *   model        string    explicit model override
 *   max_tokens   int
 *   history      list<array{role: 'user'|'assistant', content: string}>  previous turns
 *   images       list<array{media_type: string, data: string}>  base64 images attached to the user message (vision)
 *   json_schema  array     request a JSON reply matching the schema (callers must still validate)
 *   pii          array     known personal values to pseudonymise: ['name' => [...], 'email' => [...], 'phone' => [...], 'plate' => [...], 'vin' => [...]]
 *   pseudonymizer Pseudonymizer  reuse a mapping across calls
 *   pseudonymize bool      false = the caller already masked what must be masked (public chat: visitor text only)
 */
class AiManager
{
    protected ?AiProviderInterface $provider = null;

    public function __construct(
        protected AiSettings $settings,
        protected BudgetGuard $budget,
    ) {}

    public function settings(): AiSettings
    {
        return $this->settings;
    }

    /**
     * True when the master switch is on and a provider, key and model are set. Callers must provide a deterministic
     * fallback when this is false.
     */
    public function isConfigured(): bool
    {
        if (! $this->settings->masterEnabled()) {
            return false;
        }

        return $this->hasCredentials();
    }

    /**
     * Provider + key + model present (regardless of the master switch) – used by the connection test.
     */
    public function hasCredentials(): bool
    {
        $provider = $this->settings->provider();

        if ($provider === null || $this->settings->model() === null) {
            return false;
        }

        if ($provider === AiSettings::PROVIDER_OPENAI_COMPATIBLE) {
            return $this->settings->baseUrl() !== null && $this->settings->hasApiKey();
        }

        return $this->settings->hasApiKey();
    }

    /**
     * Configured AND the given feature is switched on.
     */
    public function isAvailable(string $feature): bool
    {
        return $this->isConfigured() && $this->settings->featureEnabled($feature);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public function generate(string $feature, string $system, string $user, array $options = []): AiResult
    {
        $blocked = $this->preflight($feature, $this->userIdFor($feature, $options));

        if ($blocked !== null) {
            return $blocked;
        }

        $provider = $this->provider();
        $pseudonymizer = $this->pseudonymizerFor($options);

        $mask = fn (string $text): string => $pseudonymizer ? $pseudonymizer->pseudonymize($text) : $text;

        $messages = [];

        foreach ((array) ($options['history'] ?? []) as $turn) {
            $content = $mask((string) ($turn['content'] ?? ''));

            if ($content === '') {
                continue;
            }

            $messages[] = ($turn['role'] ?? 'user') === 'assistant'
                ? $provider->assistantMessage($content)
                : $provider->userMessage($content);
        }

        $messages[] = $provider->userMessage($mask($user), (array) ($options['images'] ?? []));

        [$response, $error] = $this->send($feature, $mask($system), $messages, $options);

        if ($error !== null) {
            return $error;
        }

        if ($response->stop === ProviderResponse::STOP_REFUSAL) {
            return AiResult::failure(__('ai.errors.refused'), 'refused');
        }

        $text = trim($response->text);

        if ($text === '') {
            return AiResult::failure(__('ai.errors.empty'), 'empty');
        }

        if ($pseudonymizer) {
            $text = $pseudonymizer->restore($text);
        }

        return AiResult::success(
            $text,
            $response->tokensIn,
            $response->tokensOut,
            $this->settings->cost($response->tokensIn, $response->tokensOut),
            ['stop' => $response->stop],
        );
    }

    /**
     * Low-level single model call with provider-native messages (used by tool-use loops). Applies the same
     * gates and accounting as generate(). Returns [ProviderResponse|null, AiResult|null (failure)].
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<string, mixed>  $options  + 'tools' => list<array{name, description, schema}>
     * @return array{0: ProviderResponse|null, 1: AiResult|null}
     */
    public function send(string $feature, string $system, array $messages, array $options = []): array
    {
        $userId = $this->userIdFor($feature, $options);
        $blocked = $this->preflight($feature, $userId);

        if ($blocked !== null) {
            return [null, $blocked];
        }

        $provider = $this->provider();
        $channel = (string) ($options['channel'] ?? (in_array(AiFeature::flagFor($feature), AiFeature::PUBLIC_FEATURES, true) ? 'public' : 'admin'));
        $model = (string) ($options['model'] ?? $this->settings->model($channel));

        $request = new ChatRequest(
            model: $model,
            system: $system,
            messages: $messages,
            maxTokens: max(64, min(32000, (int) ($options['max_tokens'] ?? $this->settings->maxTokens()))),
            temperature: $this->settings->temperature(),
            tools: (array) ($options['tools'] ?? []),
            jsonSchema: isset($options['json_schema']) && is_array($options['json_schema']) ? $options['json_schema'] : null,
            effort: $this->settings->effort(),
            timeout: $this->settings->timeout(),
            refusalFallback: $this->settings->bool('ai.refusal_fallback'),
        );

        try {
            $response = $provider->chat($request);
        } catch (ProviderException $e) {
            $this->log($feature, $provider->name(), $model, $userId, 0, 0, 'error');

            // Category + status only: no prompt, no headers, no key.
            Log::warning('AI provider call failed', [
                'feature' => $feature,
                'provider' => $provider->name(),
                'category' => $e->category,
                'status' => $e->status,
            ]);

            return [null, AiResult::failure(__('ai.errors.provider'), 'provider_error:'.$e->category)];
        } catch (Throwable $e) {
            $this->log($feature, $provider->name(), $model, $userId, 0, 0, 'error');

            Log::warning('AI call failed', ['feature' => $feature, 'exception' => class_basename($e)]);

            return [null, AiResult::failure(__('ai.errors.provider'), 'provider_error')];
        }

        $this->log(
            $feature,
            $provider->name(),
            $response->model ?: $model,
            $userId,
            $response->tokensIn,
            $response->tokensOut,
            $response->stop === ProviderResponse::STOP_REFUSAL ? 'refused' : 'ok',
        );

        return [$response, null];
    }

    /**
     * Gate checks shared by every call. Returns a failure result or null when the call may proceed.
     */
    public function preflight(string $feature, ?int $userId = null): ?AiResult
    {
        if (! $this->isConfigured()) {
            return AiResult::failure(__('ai.errors.not_configured'), 'not_configured');
        }

        if (! $this->settings->featureEnabled($feature)) {
            return AiResult::failure(__('ai.errors.feature_disabled'), 'feature_disabled');
        }

        $scope = $this->budget->blockedBy($feature, $userId);

        if ($scope !== null) {
            $this->log($feature, (string) $this->settings->provider(), null, $userId, 0, 0, 'blocked');

            return AiResult::failure(__('ai.errors.budget_exceeded'), 'budget_exceeded:'.$scope);
        }

        return null;
    }

    /**
     * Minimal round trip used by the "Testează conexiunea" action. Works with the master switch off.
     */
    public function testConnection(): AiResult
    {
        if (! $this->hasCredentials()) {
            return AiResult::failure(__('ai.errors.not_configured'), 'not_configured');
        }

        $provider = $this->provider();
        $model = (string) $this->settings->model();

        try {
            $response = $provider->chat(new ChatRequest(
                model: $model,
                system: 'Connection test. Reply with the single word: OK',
                messages: [$provider->userMessage('ping')],
                maxTokens: 256,
                effort: 'low',
                timeout: min(30, $this->settings->timeout()),
                refusalFallback: false,
            ));
        } catch (ProviderException $e) {
            $this->log(AiFeature::CONNECTION_TEST, $provider->name(), $model, auth()->id(), 0, 0, 'error');

            return AiResult::failure(__('ai.errors.test_failed', ['reason' => $e->getMessage()]), 'provider_error:'.$e->category);
        } catch (Throwable $e) {
            return AiResult::failure(__('ai.errors.test_failed', ['reason' => class_basename($e)]), 'provider_error');
        }

        $this->log(AiFeature::CONNECTION_TEST, $provider->name(), $response->model ?: $model, auth()->id(), $response->tokensIn, $response->tokensOut, 'ok');

        return AiResult::success(
            trim($response->text) !== '' ? trim($response->text) : 'OK',
            $response->tokensIn,
            $response->tokensOut,
            $this->settings->cost($response->tokensIn, $response->tokensOut),
            ['model' => $response->model ?: $model],
        );
    }

    public function provider(): AiProviderInterface
    {
        if ($this->provider !== null) {
            return $this->provider;
        }

        // Built per call so that a settings change (new key / provider) applies immediately.
        $key = (string) $this->settings->apiKey();

        return match ($this->settings->provider()) {
            AiSettings::PROVIDER_OPENAI_COMPATIBLE => new OpenAiCompatibleProvider($key, $this->settings->baseUrl()),
            default => new AnthropicProvider($key, $this->settings->baseUrl()),
        };
    }

    /**
     * Force a specific provider instance (custom drivers / tests). Pass null to go back to the settings-driven one.
     */
    public function useProvider(?AiProviderInterface $provider): void
    {
        $this->provider = $provider;
    }

    /**
     * A pseudonymiser when personal data must not be sent to the provider (setting "ai.send_pii" off), else null.
     */
    public function newPseudonymizer(): ?Pseudonymizer
    {
        return $this->settings->bool('ai.send_pii') ? null : new Pseudonymizer;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    protected function pseudonymizerFor(array $options): ?Pseudonymizer
    {
        if ($this->settings->bool('ai.send_pii') || ($options['pseudonymize'] ?? true) === false) {
            return null;
        }

        $pseudonymizer = ($options['pseudonymizer'] ?? null) instanceof Pseudonymizer ? $options['pseudonymizer'] : new Pseudonymizer;

        return $pseudonymizer->learn((array) ($options['pii'] ?? []));
    }

    /**
     * @param  array<string, mixed>  $options
     */
    protected function userIdFor(string $feature, array $options): ?int
    {
        if (array_key_exists('user_id', $options)) {
            return $options['user_id'] === null ? null : (int) $options['user_id'];
        }

        if (in_array(AiFeature::flagFor($feature), AiFeature::PUBLIC_FEATURES, true)) {
            return null;
        }

        $id = auth()->id();

        return $id === null ? null : (int) $id;
    }

    protected function log(string $feature, string $provider, ?string $model, ?int $userId, int $in, int $out, string $status): void
    {
        try {
            AiUsageLog::query()->create([
                'feature' => mb_substr($feature, 0, 64),
                'provider' => $provider ?: null,
                'model' => $model ? mb_substr($model, 0, 128) : null,
                'user_id' => $userId,
                'tokens_in' => $in,
                'tokens_out' => $out,
                'cost_estimate' => $this->settings->cost($in, $out),
                'status' => $status,
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
