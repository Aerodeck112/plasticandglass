<?php

namespace App\Services\Ai\Providers;

/**
 * Provider-neutral description of one model call.
 *
 * `messages` are provider-native message arrays (built with AiProviderInterface::userMessage() /
 * toolResultMessages() and ProviderResponse::$assistantMessage) so that tool-use loops can echo the
 * assistant turn back unchanged.
 */
final class ChatRequest
{
    /**
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array{name: string, description: string, schema: array<string, mixed>}>  $tools
     * @param  array<string, mixed>|null  $jsonSchema
     */
    public function __construct(
        public readonly string $model,
        public readonly string $system,
        public readonly array $messages,
        public readonly int $maxTokens = 4096,
        public readonly ?float $temperature = null,
        public readonly array $tools = [],
        public readonly ?array $jsonSchema = null,
        public readonly string $effort = 'low',
        public readonly int $timeout = 45,
        public readonly bool $refusalFallback = true,
    ) {}
}
