<?php

namespace App\Services\Prospecting\Connectors;

use App\Enums\ProspectSourceType;
use App\Models\ProspectSource;
use App\Services\Prospecting\Http\FetchException;
use App\Services\Prospecting\Http\SafeHttpFetcher;
use App\Services\Prospecting\ProspectCandidate;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Generic JSON API connector so an official / licensed data provider can be plugged in from the admin panel
 * without code. Disabled until an admin configures and enables it; nothing is called without configuration.
 *
 * config: {
 *   endpoint: string, query: {k: v}, auth_header_name: ?string, auth_header_value: ?string (encrypted with Crypt),
 *   items_path: ?string (dot path to the array of companies; empty = root),
 *   mapping: { company_name: "dot.path", cui: …, website: …, general_email: …, phone: …, locality: …, county: …, address: …, industry: …, legal_name: … },
 *   pagination: { type: none|page|next_url, param: "page", start: 1, next_path: "links.next", max_pages: 3 }
 * }
 */
class JsonApiConnector implements ProspectSourceConnector
{
    public function __construct(protected SafeHttpFetcher $fetcher) {}

    public function type(): ProspectSourceType
    {
        return ProspectSourceType::Api;
    }

    public function discover(ProspectSource $source, ?array $cursor, int $limit): DiscoveryBatch
    {
        $config = $source->config ?? [];

        if ($this->validateConfig($config) !== []) {
            return new DiscoveryBatch(messages: [(string) __('growth.sources.errors.not_configured', ['source' => $source->name])]);
        }

        $pagination = (array) ($config['pagination'] ?? []);
        $type = $pagination['type'] ?? 'none';
        $maxPages = max(1, min(20, (int) ($pagination['max_pages'] ?? 3)));
        $pageIndex = (int) ($cursor['index'] ?? 0);
        $url = $this->pageUrl($config, $cursor);

        $result = $this->fetcher->fetch($url, [
            'respect_robots' => false, // a configured API endpoint, not a crawled page
            'headers' => $this->authHeaders($config),
            'accept' => 'application/json',
        ]);

        $json = $result->json();

        if (! $result->ok() || $json === null) {
            return new DiscoveryBatch(messages: [(string) __('growth.sources.errors.api_response', ['status' => $result->status])]);
        }

        $items = blank($config['items_path'] ?? null) ? $json : Arr::get($json, $config['items_path']);
        $candidates = [];

        foreach (is_array($items) ? array_slice(array_values($items), 0, max(1, $limit)) : [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $data = [];

            foreach ((array) ($config['mapping'] ?? []) as $field => $path) {
                if (in_array($field, ProspectCandidate::FIELDS, true) && filled($path)) {
                    $value = Arr::get($item, $path);
                    $data[$field] = is_scalar($value) ? (string) $value : null;
                }
            }

            if (filled($data['company_name'] ?? null)) {
                $candidates[] = new ProspectCandidate($data, $source->key, $this->publicEndpoint($config));
            }
        }

        $next = null;

        if ($pageIndex + 1 < $maxPages && $candidates !== []) {
            if ($type === 'page') {
                $next = ['index' => $pageIndex + 1];
            } elseif ($type === 'next_url' && filled($nextUrl = Arr::get($json, (string) ($pagination['next_path'] ?? 'next')))
                && is_string($nextUrl)
                && parse_url($nextUrl, PHP_URL_HOST) === parse_url((string) $config['endpoint'], PHP_URL_HOST)) {
                $next = ['index' => $pageIndex + 1, 'url' => $nextUrl];
            }
        }

        return new DiscoveryBatch($candidates, $next);
    }

    public function test(ProspectSource $source): ConnectorTestResult
    {
        $errors = $this->validateConfig($source->config ?? []);

        if ($errors !== []) {
            return new ConnectorTestResult(false, implode(' ', $errors));
        }

        try {
            $batch = $this->discover($source, null, 5);
        } catch (FetchException $e) {
            return new ConnectorTestResult(false, $e->getMessage());
        }

        if ($batch->candidates === []) {
            return new ConnectorTestResult(false, $batch->messages[0] ?? (string) __('growth.sources.test.no_items'));
        }

        return new ConnectorTestResult(
            true,
            (string) __('growth.sources.test.items_found', ['count' => count($batch->candidates)]),
            array_map(fn (ProspectCandidate $c) => (string) $c->get('company_name'), $batch->candidates),
        );
    }

    public function validateConfig(array $config): array
    {
        $errors = [];

        if (blank($config['endpoint'] ?? null) || ! preg_match('#^https://#i', (string) $config['endpoint'])) {
            $errors[] = (string) __('growth.sources.errors.endpoint_https');
        }

        if (blank(Arr::get($config, 'mapping.company_name'))) {
            $errors[] = (string) __('growth.sources.errors.mapping_name');
        }

        return $errors;
    }

    /**
     * Encrypt the auth header value before it is stored in the source config.
     */
    public static function encryptSecret(?string $plain): ?string
    {
        return filled($plain) ? Crypt::encryptString($plain) : null;
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, string>
     */
    protected function authHeaders(array $config): array
    {
        $name = trim((string) ($config['auth_header_name'] ?? ''));
        $encrypted = $config['auth_header_value'] ?? null;

        if ($name === '' || blank($encrypted) || ! preg_match('/^[A-Za-z0-9\-]+$/', $name)) {
            return [];
        }

        try {
            return [$name => Crypt::decryptString((string) $encrypted)];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>|null  $cursor
     */
    protected function pageUrl(array $config, ?array $cursor): string
    {
        if (filled($cursor['url'] ?? null)) {
            return (string) $cursor['url'];
        }

        $query = array_filter((array) ($config['query'] ?? []), fn ($v) => is_scalar($v));
        $pagination = (array) ($config['pagination'] ?? []);

        if (($pagination['type'] ?? 'none') === 'page') {
            $query[(string) ($pagination['param'] ?? 'page')] = (int) ($pagination['start'] ?? 1) + (int) ($cursor['index'] ?? 0);
        }

        $endpoint = (string) $config['endpoint'];

        return $query === [] ? $endpoint : $endpoint.(str_contains($endpoint, '?') ? '&' : '?').http_build_query($query);
    }

    /**
     * Endpoint without query string (query parameters may hold keys) – stored as the fact source.
     *
     * @param  array<string, mixed>  $config
     */
    protected function publicEndpoint(array $config): string
    {
        return explode('?', (string) $config['endpoint'])[0];
    }
}
