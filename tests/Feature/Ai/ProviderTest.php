<?php

namespace Tests\Feature\Ai;

use App\Models\AiUsageLog;
use App\Services\Ai\AiFeature;
use App\Services\Ai\AiManager;
use App\Services\Ai\Providers\AnthropicProvider;
use App\Services\Ai\Providers\ChatRequest;
use App\Services\Ai\Providers\OpenAiCompatibleProvider;
use App\Services\Ai\Providers\ProviderException;
use App\Services\Ai\Providers\ProviderResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ProviderTest extends AiTestCase
{
    public function test_anthropic_request_shape(): void
    {
        $this->configureAi();
        $this->fakeAnthropic($this->anthropicBody('Salut', 'end_turn', 120, 30));

        $result = app(AiManager::class)->generate(AiFeature::ADMIN_ASSISTANT, 'SYSTEM RULES', 'Întrebare', [
            'user_id' => null,
            'history' => [['role' => 'user', 'content' => 'mai devreme'], ['role' => 'assistant', 'content' => 'răspuns']],
            'json_schema' => ['type' => 'object'],
            'max_tokens' => 900,
        ]);

        $this->assertTrue($result->ok);
        $this->assertSame('Salut', $result->text);
        $this->assertSame(120, $result->tokensIn);
        $this->assertSame(30, $result->tokensOut);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $data = $request->data();

            return $request->url() === 'https://api.anthropic.com/v1/messages'
                && $request->method() === 'POST'
                && $request->header('x-api-key') === [self::KEY]
                && $request->header('anthropic-version') === [AnthropicProvider::API_VERSION]
                && ! $request->hasHeader('Authorization')
                && $data['model'] === 'claude-opus-5-5'
                && $data['max_tokens'] === 900
                && $data['system'][0]['text'] === 'SYSTEM RULES'
                && $data['system'][0]['cache_control'] === ['type' => 'ephemeral']
                && count($data['messages']) === 3
                && $data['messages'][0] === ['role' => 'user', 'content' => 'mai devreme']
                && $data['messages'][1] === ['role' => 'assistant', 'content' => 'răspuns']
                && $data['messages'][2] === ['role' => 'user', 'content' => 'Întrebare']
                && $data['output_config']['format'] === ['type' => 'json_schema', 'schema' => ['type' => 'object']]
                && in_array($data['output_config']['effort'], ['low', 'medium', 'high'], true)
                && ! array_key_exists('temperature', $data)
                && ! array_key_exists('top_p', $data)
                && ! array_key_exists('tools', $data)
                // the key travels in the header only
                && ! str_contains($request->body(), self::KEY);
        });
    }

    public function test_anthropic_vision_tools_and_refusal(): void
    {
        $provider = new AnthropicProvider(self::KEY);

        $message = $provider->userMessage('ce se vede?', [['media_type' => 'image/jpeg', 'data' => 'QUJD']]);
        $this->assertSame(['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => 'image/jpeg', 'data' => 'QUJD']], $message['content'][0]);
        $this->assertSame(['type' => 'text', 'text' => 'ce se vede?'], $message['content'][1]);

        $this->fakeAnthropic(
            $this->anthropicBody([
                ['type' => 'thinking', 'thinking' => '', 'signature' => 'sig'],
                ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'kpi_report', 'input' => ['period' => 'month']],
            ], 'tool_use'),
            $this->anthropicBody([], 'refusal'),
        );

        $request = new ChatRequest(
            model: 'claude-opus-5-5',
            system: 's',
            messages: [$provider->userMessage('x')],
            maxTokens: 500,
            tools: [['name' => 'kpi_report', 'description' => 'd', 'schema' => ['type' => 'object', 'properties' => new \stdClass]]],
        );

        $response = $provider->chat($request);

        $this->assertSame(ProviderResponse::STOP_TOOL_USE, $response->stop);
        $this->assertSame([['id' => 'toolu_1', 'name' => 'kpi_report', 'input' => ['period' => 'month']]], $response->toolCalls);
        // the assistant turn is echoed back unchanged (thinking block included)
        $this->assertSame('thinking', $response->assistantMessage['content'][0]['type']);

        $results = $provider->toolResultMessages([['id' => 'toolu_1', 'content' => 'data'], ['id' => 'toolu_2', 'content' => 'err', 'is_error' => true]]);
        $this->assertCount(1, $results);
        $this->assertSame('user', $results[0]['role']);
        $this->assertSame(['type' => 'tool_result', 'tool_use_id' => 'toolu_1', 'content' => 'data'], $results[0]['content'][0]);
        $this->assertTrue($results[0]['content'][1]['is_error']);

        $this->assertSame(ProviderResponse::STOP_REFUSAL, $provider->chat($request)->stop);

        Http::assertSent(function (Request $request): bool {
            $data = $request->data();

            return $data['tools'][0]['name'] === 'kpi_report'
                && isset($data['tools'][0]['input_schema'])
                && $data['tool_choice'] === ['type' => 'auto'];
        });
    }

    public function test_openai_compatible_request_shape(): void
    {
        $this->configureAi([
            'ai.provider' => 'openai_compatible',
            'ai.base_url' => 'https://llm.example.test/v1/',
            'ai.model' => 'local-model',
            'ai.temperature' => 0.2,
        ]);

        Http::fake(['llm.example.test/*' => Http::response([
            'model' => 'local-model',
            'choices' => [['finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => 'Bună']]],
            'usage' => ['prompt_tokens' => 50, 'completion_tokens' => 10],
        ])]);

        $result = app(AiManager::class)->generate(AiFeature::ADMIN_ASSISTANT, 'SYS', 'Salut', [
            'user_id' => null,
            'json_schema' => ['type' => 'object'],
            'images' => [['media_type' => 'image/jpeg', 'data' => 'QUJD']],
        ]);

        $this->assertTrue($result->ok, (string) $result->error);
        $this->assertSame('Bună', $result->text);
        $this->assertSame(50, $result->tokensIn);
        $this->assertSame(10, $result->tokensOut);

        Http::assertSent(function (Request $request): bool {
            $data = $request->data();

            return $request->url() === 'https://llm.example.test/v1/chat/completions'
                && $request->header('Authorization') === ['Bearer '.self::KEY]
                && ! $request->hasHeader('x-api-key')
                && $data['model'] === 'local-model'
                && $data['messages'][0] === ['role' => 'system', 'content' => 'SYS']
                && $data['messages'][1]['role'] === 'user'
                && $data['messages'][1]['content'][1]['type'] === 'image_url'
                && str_starts_with($data['messages'][1]['content'][1]['image_url']['url'], 'data:image/jpeg;base64,')
                && $data['temperature'] === 0.2
                && $data['response_format']['type'] === 'json_schema'
                && ! str_contains($request->body(), self::KEY);
        });
    }

    public function test_openai_compatible_function_calling(): void
    {
        Http::fake(['llm.example.test/*' => Http::response([
            'choices' => [['finish_reason' => 'tool_calls', 'message' => [
                'role' => 'assistant',
                'content' => null,
                'tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'kpi_report', 'arguments' => '{"period":"week"}']]],
            ]]],
            'usage' => ['prompt_tokens' => 5, 'completion_tokens' => 5],
        ])]);

        $provider = new OpenAiCompatibleProvider(self::KEY, 'https://llm.example.test/v1');
        $response = $provider->chat(new ChatRequest(
            model: 'm',
            system: 's',
            messages: [$provider->userMessage('x')],
            maxTokens: 200,
            tools: [['name' => 'kpi_report', 'description' => 'd', 'schema' => ['type' => 'object']]],
        ));

        $this->assertSame(ProviderResponse::STOP_TOOL_USE, $response->stop);
        $this->assertSame([['id' => 'call_1', 'name' => 'kpi_report', 'input' => ['period' => 'week']]], $response->toolCalls);
        $this->assertSame('call_1', $response->assistantMessage['tool_calls'][0]['id']);

        $results = $provider->toolResultMessages([['id' => 'call_1', 'content' => 'data']]);
        $this->assertSame(['role' => 'tool', 'tool_call_id' => 'call_1', 'content' => 'data'], $results[0]);

        Http::assertSent(fn (Request $request): bool => $request->data()['tools'][0]['type'] === 'function'
            && $request->data()['tools'][0]['function']['name'] === 'kpi_report'
            && $request->data()['tool_choice'] === 'auto');
    }

    public function test_transient_failure_is_retried_exactly_once(): void
    {
        $this->configureAi();

        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push(['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'x']], 529)
            ->push($this->anthropicBody('după reîncercare'))]);

        $result = app(AiManager::class)->generate(AiFeature::ADMIN_ASSISTANT, 's', 'u', ['user_id' => null]);

        $this->assertTrue($result->ok);
        $this->assertSame('după reîncercare', $result->text);
        Http::assertSentCount(2);
    }

    public function test_persistent_failure_stops_after_one_retry_and_non_transient_errors_are_not_retried(): void
    {
        $this->configureAi();

        Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['type' => 'api_error']], 500)]);
        $result = app(AiManager::class)->generate(AiFeature::ADMIN_ASSISTANT, 's', 'u', ['user_id' => null]);
        $this->assertFalse($result->ok);
        $this->assertSame('provider_error:provider_unavailable', $result->errorCode);
        Http::assertSentCount(2);

        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['type' => 'invalid_request_error']], 400)]);
        $result = app(AiManager::class)->generate(AiFeature::ADMIN_ASSISTANT, 's', 'u', ['user_id' => null]);
        $this->assertSame('provider_error:invalid_request', $result->errorCode);
        Http::assertSentCount(1);
    }

    public function test_api_key_never_appears_in_errors_logs_or_usage_rows(): void
    {
        $this->configureAi();

        Log::spy();

        // The provider echoes the key back in its error message, as some gateways do.
        Http::fake(['api.anthropic.com/*' => Http::response([
            'type' => 'error',
            'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key: '.self::KEY],
        ], 401)]);

        $manager = app(AiManager::class);
        $result = $manager->generate(AiFeature::ADMIN_ASSISTANT, 'system secret prompt', 'user prompt text', ['user_id' => null]);
        $test = $manager->testConnection();

        $this->assertFalse($result->ok);
        $this->assertSame('provider_error:authentication_failed', $result->errorCode);

        foreach ([$result->error, $result->errorCode, json_encode($result->meta), $test->error, $test->errorCode] as $text) {
            $this->assertStringNotContainsString(self::KEY, (string) $text);
            $this->assertStringNotContainsString('SECRET', (string) $text);
        }

        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context = []): bool {
            $dump = $message.json_encode($context);

            return ! str_contains($dump, self::KEY) && ! str_contains($dump, 'prompt');
        });

        try {
            (new AnthropicProvider(self::KEY))->chat(new ChatRequest(model: 'm', system: 's', messages: [], maxTokens: 100));
            $this->fail('Expected a ProviderException.');
        } catch (ProviderException $e) {
            $this->assertStringNotContainsString(self::KEY, $e->getMessage().$e->getTraceAsString().json_encode([$e->category, $e->status]));
            $this->assertSame('authentication_failed', $e->category);
        }

        $this->assertStringNotContainsString(self::KEY, (string) json_encode(AiUsageLog::query()->get()->toArray()));

        // Stored encrypted, never in clear text.
        $this->assertStringNotContainsString(self::KEY, (string) json_encode(\DB::table('settings')->get()));
        $this->assertTrue(settings()->isEncrypted('ai.api_key'));
    }

    public function test_connection_errors_are_sanitised(): void
    {
        $this->configureAi();

        Http::fake(fn () => throw new ConnectionException('cURL error 28: timeout for https://api.anthropic.com/v1/messages key='.self::KEY));

        $result = app(AiManager::class)->generate(AiFeature::ADMIN_ASSISTANT, 's', 'u', ['user_id' => null]);

        $this->assertFalse($result->ok);
        $this->assertSame('provider_error:connection_failed', $result->errorCode);
        $this->assertStringNotContainsString(self::KEY, (string) $result->error);
        $this->assertStringNotContainsString('cURL', (string) $result->error);
        $this->assertSame(1, AiUsageLog::query()->where('status', 'error')->count());
    }
}
