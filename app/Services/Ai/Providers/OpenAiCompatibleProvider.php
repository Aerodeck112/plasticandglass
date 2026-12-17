<?php

namespace App\Services\Ai\Providers;

/**
 * Any OpenAI-compatible Chat Completions endpoint: POST {base_url}/chat/completions with a Bearer key.
 */
class OpenAiCompatibleProvider extends AbstractHttpProvider
{
    public function name(): string
    {
        return 'openai_compatible';
    }

    public function chat(ChatRequest $request): ProviderResponse
    {
        if ($this->baseUrl === null) {
            throw new ProviderException('not_configured');
        }

        $headers = $this->apiKey !== '' ? ['Authorization' => 'Bearer '.$this->apiKey] : [];

        $payload = [
            'model' => $request->model,
            'max_tokens' => $request->maxTokens,
            'messages' => array_merge([['role' => 'system', 'content' => $request->system]], $request->messages),
        ];

        if ($request->temperature !== null) {
            $payload['temperature'] = $request->temperature;
        }

        if ($request->jsonSchema !== null) {
            $payload['response_format'] = [
                'type' => 'json_schema',
                'json_schema' => ['name' => 'reply', 'strict' => true, 'schema' => $request->jsonSchema],
            ];
        }

        if ($request->tools !== []) {
            $payload['tools'] = array_map(fn (array $tool): array => [
                'type' => 'function',
                'function' => [
                    'name' => $tool['name'],
                    'description' => $tool['description'],
                    'parameters' => $tool['schema'],
                ],
            ], $request->tools);
            $payload['tool_choice'] = 'auto';
        }

        $json = $this->post($this->baseUrl.'/chat/completions', $headers, $payload, $request->timeout);

        $choice = is_array($json['choices'][0] ?? null) ? $json['choices'][0] : [];
        $message = is_array($choice['message'] ?? null) ? $choice['message'] : [];
        $text = is_string($message['content'] ?? null) ? $message['content'] : '';
        $toolCalls = [];

        foreach (is_array($message['tool_calls'] ?? null) ? $message['tool_calls'] : [] as $call) {
            $arguments = json_decode((string) data_get($call, 'function.arguments', '{}'), true);

            $toolCalls[] = [
                'id' => (string) ($call['id'] ?? ''),
                'name' => (string) data_get($call, 'function.name', ''),
                'input' => is_array($arguments) ? $arguments : [],
            ];
        }

        $finish = $choice['finish_reason'] ?? null;

        $stop = match (true) {
            $toolCalls !== [] => ProviderResponse::STOP_TOOL_USE,
            $finish === 'length' => ProviderResponse::STOP_MAX_TOKENS,
            $finish === 'content_filter' => ProviderResponse::STOP_REFUSAL,
            default => ProviderResponse::STOP_END,
        };

        $assistant = ['role' => 'assistant', 'content' => $message['content'] ?? null];

        if (isset($message['tool_calls'])) {
            $assistant['tool_calls'] = $message['tool_calls'];
        }

        return new ProviderResponse(
            text: $text,
            stop: $stop,
            tokensIn: (int) data_get($json, 'usage.prompt_tokens', 0),
            tokensOut: (int) data_get($json, 'usage.completion_tokens', 0),
            toolCalls: $toolCalls,
            assistantMessage: $assistant,
            model: is_string($json['model'] ?? null) ? $json['model'] : null,
        );
    }

    public function userMessage(string $text, array $images = []): array
    {
        if ($images === []) {
            return ['role' => 'user', 'content' => $text];
        }

        $content = [['type' => 'text', 'text' => $text]];

        foreach ($images as $image) {
            $content[] = [
                'type' => 'image_url',
                'image_url' => ['url' => 'data:'.$image['media_type'].';base64,'.$image['data']],
            ];
        }

        return ['role' => 'user', 'content' => $content];
    }

    public function assistantMessage(string $text): array
    {
        return ['role' => 'assistant', 'content' => $text];
    }

    public function toolResultMessages(array $results): array
    {
        return array_map(fn (array $result): array => [
            'role' => 'tool',
            'tool_call_id' => $result['id'],
            'content' => $result['content'],
        ], $results);
    }
}
