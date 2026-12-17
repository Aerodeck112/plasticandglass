<?php

namespace App\Services\Ai\Providers;

/**
 * Anthropic Messages API (https://api.anthropic.com/v1/messages) over the Laravel HTTP client.
 *
 * Notes for the current API version:
 *  - sampling parameters (temperature/top_p/top_k) are rejected, so they are never sent;
 *  - thinking is adaptive / always on for current models – depth is steered with `output_config.effort`;
 *  - structured replies use `output_config.format` (JSON schema); forced `tool_choice` is not used;
 *  - in a tool loop the assistant content (incl. thinking blocks) is echoed back unchanged;
 *  - `stop_reason: "refusal"` is surfaced as ProviderResponse::STOP_REFUSAL.
 */
class AnthropicProvider extends AbstractHttpProvider
{
    public const API_VERSION = '2026-10-21';

    public const DEFAULT_BASE_URL = 'https://api.anthropic.com';

    public const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    public function name(): string
    {
        return 'anthropic';
    }

    public function chat(ChatRequest $request): ProviderResponse
    {
        $headers = [
            'x-api-key' => $this->apiKey,
            'anthropic-version' => self::API_VERSION,
        ];

        $payload = [
            'model' => $request->model,
            'max_tokens' => $request->maxTokens,
            'system' => [[
                'type' => 'text',
                'text' => $request->system,
                'cache_control' => ['type' => 'ephemeral'],
            ]],
            'messages' => $request->messages,
        ];

        $outputConfig = ['effort' => $request->effort];

        if ($request->jsonSchema !== null) {
            $outputConfig['format'] = ['type' => 'json_schema', 'schema' => $request->jsonSchema];
        }

        $payload['output_config'] = $outputConfig;

        if ($request->tools !== []) {
            $payload['tools'] = array_map(fn (array $tool): array => [
                'name' => $tool['name'],
                'description' => $tool['description'],
                'input_schema' => $tool['schema'],
            ], $request->tools);
            $payload['tool_choice'] = ['type' => 'auto'];
        }

        if ($request->refusalFallback && $this->supportsServerFallback($request->model)) {
            $headers['anthropic-beta'] = self::FALLBACK_BETA;
            $payload['fallbacks'] = 'default';
        }

        $json = $this->post(($this->baseUrl ?: self::DEFAULT_BASE_URL).'/v1/messages', $headers, $payload, $request->timeout);

        $content = is_array($json['content'] ?? null) ? $json['content'] : [];
        $text = '';
        $toolCalls = [];

        foreach ($content as $block) {
            if (($block['type'] ?? null) === 'text') {
                $text .= (string) ($block['text'] ?? '');
            } elseif (($block['type'] ?? null) === 'tool_use') {
                $toolCalls[] = [
                    'id' => (string) ($block['id'] ?? ''),
                    'name' => (string) ($block['name'] ?? ''),
                    'input' => is_array($block['input'] ?? null) ? $block['input'] : [],
                ];
            }
        }

        $usage = is_array($json['usage'] ?? null) ? $json['usage'] : [];

        // input_tokens is only the uncached remainder – cached reads/writes are counted too (at the full input price,
        // which slightly over-estimates cost: the safe direction for budgets).
        $tokensIn = (int) ($usage['input_tokens'] ?? 0)
            + (int) ($usage['cache_creation_input_tokens'] ?? 0)
            + (int) ($usage['cache_read_input_tokens'] ?? 0);

        $stop = match ($json['stop_reason'] ?? null) {
            'tool_use' => ProviderResponse::STOP_TOOL_USE,
            'max_tokens' => ProviderResponse::STOP_MAX_TOKENS,
            'refusal' => ProviderResponse::STOP_REFUSAL,
            default => ProviderResponse::STOP_END,
        };

        return new ProviderResponse(
            text: $text,
            stop: $stop,
            tokensIn: $tokensIn,
            tokensOut: (int) ($usage['output_tokens'] ?? 0),
            toolCalls: $toolCalls,
            assistantMessage: ['role' => 'assistant', 'content' => $content],
            model: is_string($json['model'] ?? null) ? $json['model'] : null,
        );
    }

    public function userMessage(string $text, array $images = []): array
    {
        if ($images === []) {
            return ['role' => 'user', 'content' => $text];
        }

        $content = [];

        foreach ($images as $image) {
            $content[] = [
                'type' => 'image',
                'source' => ['type' => 'base64', 'media_type' => $image['media_type'], 'data' => $image['data']],
            ];
        }

        $content[] = ['type' => 'text', 'text' => $text];

        return ['role' => 'user', 'content' => $content];
    }

    public function assistantMessage(string $text): array
    {
        return ['role' => 'assistant', 'content' => $text];
    }

    public function toolResultMessages(array $results): array
    {
        // All results of one assistant turn go back in a single user message.
        return [[
            'role' => 'user',
            'content' => array_map(fn (array $result): array => array_filter([
                'type' => 'tool_result',
                'tool_use_id' => $result['id'],
                'content' => $result['content'],
                'is_error' => ($result['is_error'] ?? false) ?: null,
            ], fn ($value) => $value !== null), $results),
        ]];
    }

    /**
     * Server-side refusal fallbacks exist for the Opus 5.x / Sonnet 5.5 / Fable families on the first-party API.
     */
    protected function supportsServerFallback(string $model): bool
    {
        if ($this->baseUrl !== null && $this->baseUrl !== self::DEFAULT_BASE_URL) {
            return false;
        }

        return (bool) preg_match('/^claude-(opus-5|sonnet-5-5|fable-5)/', $model);
    }
}
