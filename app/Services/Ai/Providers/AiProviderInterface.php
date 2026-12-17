<?php

namespace App\Services\Ai\Providers;

interface AiProviderInterface
{
    public function name(): string;

    /**
     * Perform one model call.
     *
     * @throws ProviderException sanitised – never contains secrets
     */
    public function chat(ChatRequest $request): ProviderResponse;

    /**
     * Build a provider-native user message.
     *
     * @param  array<int, array{media_type: string, data: string}>  $images  base64-encoded images
     * @return array<string, mixed>
     */
    public function userMessage(string $text, array $images = []): array;

    /**
     * Build a provider-native assistant message from plain text (for replaying stored history).
     *
     * @return array<string, mixed>
     */
    public function assistantMessage(string $text): array;

    /**
     * Provider-native message(s) carrying tool results, to append after ProviderResponse::$assistantMessage.
     *
     * @param  array<int, array{id: string, name: string, content: string, is_error?: bool}>  $results
     * @return array<int, array<string, mixed>>
     */
    public function toolResultMessages(array $results): array;
}
