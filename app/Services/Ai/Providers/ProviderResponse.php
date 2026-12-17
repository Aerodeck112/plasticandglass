<?php

namespace App\Services\Ai\Providers;

final class ProviderResponse
{
    public const STOP_END = 'end';

    public const STOP_TOOL_USE = 'tool_use';

    public const STOP_MAX_TOKENS = 'max_tokens';

    public const STOP_REFUSAL = 'refusal';

    /**
     * @param  array<int, array{id: string, name: string, input: array<string, mixed>}>  $toolCalls
     * @param  array<string, mixed>  $assistantMessage  provider-native assistant message to append to the history
     */
    public function __construct(
        public readonly string $text,
        public readonly string $stop,
        public readonly int $tokensIn,
        public readonly int $tokensOut,
        public readonly array $toolCalls = [],
        public readonly array $assistantMessage = [],
        public readonly ?string $model = null,
    ) {}
}
