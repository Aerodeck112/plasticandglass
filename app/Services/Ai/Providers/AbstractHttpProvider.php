<?php

namespace App\Services\Ai\Providers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Shared HTTP plumbing: timeout, a single retry on transient failures and sanitised errors.
 */
abstract class AbstractHttpProvider implements AiProviderInterface
{
    public function __construct(
        protected readonly string $apiKey,
        protected readonly ?string $baseUrl = null,
    ) {}

    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function post(string $url, array $headers, array $payload, int $timeout): array
    {
        $response = null;

        // One initial attempt + a single retry for connection errors, 429 and 5xx.
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $response = $this->client($headers, $timeout)->post($url, $payload);
            } catch (ConnectionException) {
                if ($attempt === 2) {
                    throw new ProviderException('connection_failed');
                }

                $this->pause();

                continue;
            } catch (Throwable $e) {
                // Never surface the original message: it may contain the URL, headers or payload.
                throw new ProviderException('request_failed', null, class_basename($e));
            }

            if ($response->successful()) {
                break;
            }

            if ($attempt === 2 || ! $this->isTransient($response)) {
                throw $this->errorFrom($response);
            }

            $this->pause();
        }

        $json = $response?->json();

        if (! is_array($json)) {
            throw new ProviderException('invalid_response', $response?->status());
        }

        return $json;
    }

    /**
     * @param  array<string, string>  $headers
     */
    protected function client(array $headers, int $timeout): PendingRequest
    {
        return Http::withHeaders($headers)
            ->acceptJson()
            ->asJson()
            ->connectTimeout(10)
            ->timeout($timeout);
    }

    protected function isTransient(Response $response): bool
    {
        return $response->status() === 429 || $response->status() >= 500;
    }

    protected function pause(): void
    {
        if (! app()->runningUnitTests()) {
            usleep(600_000);
        }
    }

    protected function errorFrom(Response $response): ProviderException
    {
        $status = $response->status();

        $category = match (true) {
            $status === 401, $status === 403 => 'authentication_failed',
            $status === 404 => 'not_found',
            $status === 429 => 'rate_limited',
            $status === 400, $status === 422 => 'invalid_request',
            $status >= 500 => 'provider_unavailable',
            default => 'request_failed',
        };

        // Provider error *type* only (a short machine identifier); never the free-text message, which can echo input.
        $type = data_get($response->json(), 'error.type') ?? data_get($response->json(), 'error.code');
        $type = is_string($type) ? preg_replace('/[^a-z0-9_.-]/i', '', $type) : null;

        return new ProviderException($category, $status, $this->scrub($type ?: null));
    }

    protected function scrub(?string $text): ?string
    {
        if ($text === null || $this->apiKey === '') {
            return $text;
        }

        return str_replace($this->apiKey, '[redacted]', $text);
    }
}
