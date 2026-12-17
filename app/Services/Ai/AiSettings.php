<?php

namespace App\Services\Ai;

/**
 * Typed access to the `ai` settings group with safe defaults.
 *
 * The API key is only ever read here, on the server, right before a provider call.
 */
class AiSettings
{
    public const PROVIDER_ANTHROPIC = 'anthropic';

    public const PROVIDER_OPENAI_COMPATIBLE = 'openai_compatible';

    public const PROVIDERS = [self::PROVIDER_ANTHROPIC, self::PROVIDER_OPENAI_COMPATIBLE];

    /** Default Anthropic model (current capable Claude model) and its list price per 1M tokens (USD). */
    public const DEFAULT_ANTHROPIC_MODEL = 'claude-opus-5-5';

    public const DEFAULT_PRICE_INPUT = 4.0;

    public const DEFAULT_PRICE_OUTPUT = 20.0;

    public const EFFORTS = ['low', 'medium', 'high'];

    /** Defaults for keys that are not in the database yet (new installs / before the settings page is saved). */
    public const DEFAULTS = [
        'ai.enabled' => false,
        'ai.widget_enabled' => true,
        'ai.public_assistant_enabled' => false,
        'ai.admin_assistant_enabled' => true,
        'ai.photo_analysis_enabled' => false,
        'ai.document_extraction_enabled' => false,
        'ai.b2b_drafts_enabled' => true,
        'ai.email_drafts_enabled' => true,
        'ai.blog_drafts_enabled' => true,
        'ai.max_tokens' => 4096,
        'ai.timeout' => 45,
        'ai.effort' => 'low',
        'ai.currency' => 'USD',
        'ai.conversation_message_cap' => 30,
        'ai.public_rate_per_minute' => 6,
        'ai.public_rate_per_hour' => 40,
        'ai.public_starts_per_hour' => 10,
        'ai.public_max_input_chars' => 1000,
        'ai.photo_max_kb' => 8192,
        'ai.photo_max_per_conversation' => 4,
        'ai.send_pii' => false,
        'ai.refusal_fallback' => true,
        'ai.knowledge_top_k' => 5,
        'ai.knowledge_token_budget' => 1800,
    ];

    public const BUDGET_KEYS = [
        'daily_tokens' => 'ai.daily_token_budget',
        'daily_cost' => 'ai.daily_budget',
        'monthly_tokens' => 'ai.monthly_token_budget',
        'monthly_cost' => 'ai.monthly_budget',
    ];

    public const USER_BUDGET_KEYS = [
        'daily_tokens' => 'ai.user_daily_token_budget',
        'daily_cost' => 'ai.user_daily_budget',
        'monthly_tokens' => 'ai.user_monthly_token_budget',
        'monthly_cost' => 'ai.user_monthly_budget',
    ];

    public function get(string $key, mixed $default = null): mixed
    {
        return settings($key, $default ?? (self::DEFAULTS[$key] ?? null));
    }

    public function bool(string $key): bool
    {
        return filter_var($this->get($key), FILTER_VALIDATE_BOOLEAN);
    }

    public function int(string $key): int
    {
        return (int) ($this->get($key) ?? 0);
    }

    public function masterEnabled(): bool
    {
        return $this->bool('ai.enabled');
    }

    public function provider(): ?string
    {
        $provider = $this->get('ai.provider');

        return in_array($provider, self::PROVIDERS, true) ? $provider : null;
    }

    public function apiKey(): ?string
    {
        $key = $this->get('ai.api_key');

        return is_string($key) && trim($key) !== '' ? trim($key) : null;
    }

    public function hasApiKey(): bool
    {
        return $this->apiKey() !== null;
    }

    public function baseUrl(): ?string
    {
        $url = $this->get('ai.base_url');

        return is_string($url) && trim($url) !== '' ? rtrim(trim($url), '/') : null;
    }

    /**
     * Model for a channel ("public" | "admin"); falls back to the shared model, then to the provider default.
     */
    public function model(string $channel = 'admin'): ?string
    {
        $specific = $this->get($channel === 'public' ? 'ai.model_public' : 'ai.model_admin');
        $model = is_string($specific) && trim($specific) !== '' ? $specific : $this->get('ai.model');

        if (is_string($model) && trim($model) !== '') {
            return trim($model);
        }

        return $this->provider() === self::PROVIDER_ANTHROPIC ? self::DEFAULT_ANTHROPIC_MODEL : null;
    }

    public function maxTokens(): int
    {
        return max(256, min(32000, $this->int('ai.max_tokens')));
    }

    public function temperature(): ?float
    {
        $value = $this->get('ai.temperature');

        return is_numeric($value) ? max(0.0, min(2.0, (float) $value)) : null;
    }

    public function effort(): string
    {
        $effort = (string) $this->get('ai.effort');

        return in_array($effort, self::EFFORTS, true) ? $effort : 'low';
    }

    public function timeout(): int
    {
        return max(5, min(120, $this->int('ai.timeout')));
    }

    public function priceInput(): float
    {
        $value = $this->get('ai.price_input_per_million');

        if (is_numeric($value)) {
            return max(0.0, (float) $value);
        }

        return $this->usesDefaultAnthropicModel() ? self::DEFAULT_PRICE_INPUT : 0.0;
    }

    public function priceOutput(): float
    {
        $value = $this->get('ai.price_output_per_million');

        if (is_numeric($value)) {
            return max(0.0, (float) $value);
        }

        return $this->usesDefaultAnthropicModel() ? self::DEFAULT_PRICE_OUTPUT : 0.0;
    }

    protected function usesDefaultAnthropicModel(): bool
    {
        return $this->provider() === self::PROVIDER_ANTHROPIC && $this->model() === self::DEFAULT_ANTHROPIC_MODEL;
    }

    public function currency(): string
    {
        return (string) $this->get('ai.currency');
    }

    /**
     * Estimated cost of a call in the configured currency.
     */
    public function cost(int $tokensIn, int $tokensOut): float
    {
        return round(($tokensIn * $this->priceInput() + $tokensOut * $this->priceOutput()) / 1_000_000, 4);
    }

    /**
     * Global limits: ['daily_tokens' => ?int, 'daily_cost' => ?float, 'monthly_tokens' => ?int, 'monthly_cost' => ?float].
     *
     * @return array<string, float|null>
     */
    public function globalBudget(): array
    {
        return $this->budgetFrom(array_map(fn (string $key) => $this->get($key), self::BUDGET_KEYS));
    }

    /**
     * @return array<string, float|null>
     */
    public function userBudget(): array
    {
        return $this->budgetFrom(array_map(fn (string $key) => $this->get($key), self::USER_BUDGET_KEYS));
    }

    /**
     * @return array<string, float|null>
     */
    public function featureBudget(string $feature): array
    {
        $all = $this->get('ai.feature_budgets');

        return $this->budgetFrom(is_array($all) && is_array($all[$feature] ?? null) ? $all[$feature] : []);
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, float|null>
     */
    protected function budgetFrom(array $raw): array
    {
        $out = [];

        foreach (array_keys(self::BUDGET_KEYS) as $name) {
            $value = $raw[$name] ?? null;
            $out[$name] = is_numeric($value) && (float) $value >= 0 ? (float) $value : null;
        }

        return $out;
    }

    public function featureEnabled(string $feature): bool
    {
        if (! $this->masterEnabled()) {
            return false;
        }

        $flag = AiFeature::flagFor($feature);

        return $flag === null ? true : $this->bool(AiFeature::FLAGS[$flag]);
    }
}
