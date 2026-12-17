<?php

namespace App\Services\Prospecting\Connectors;

use App\Enums\ProspectSourceType;
use App\Models\Prospect;
use App\Models\ProspectSource;
use App\Services\Prospecting\Http\FetchException;
use App\Services\Prospecting\Http\SafeHttpFetcher;
use App\Services\Prospecting\ProspectCandidate;

/**
 * A list of company websites supplied by the admin. Each becomes a candidate; the enrichment step then reads
 * the homepage + contact/about page (robots.txt respected).
 *
 * config: { urls: string[] }
 */
class WebsiteConnector implements ProspectSourceConnector
{
    public function __construct(protected SafeHttpFetcher $fetcher) {}

    public function type(): ProspectSourceType
    {
        return ProspectSourceType::Website;
    }

    public function discover(ProspectSource $source, ?array $cursor, int $limit): DiscoveryBatch
    {
        $urls = self::urls($source->config ?? []);
        $offset = (int) ($cursor['offset'] ?? 0);
        $slice = array_slice($urls, $offset, max(1, $limit));
        $candidates = [];

        foreach ($slice as $url) {
            $domain = Prospect::domainFromUrl($url);

            if ($domain === null) {
                continue;
            }

            // Provisional name = domain; replaced by the name published on the site during enrichment.
            $candidates[] = new ProspectCandidate(['company_name' => $domain, 'website' => $url], $source->key, $url);
        }

        $next = $offset + count($slice);

        return new DiscoveryBatch($candidates, $next < count($urls) ? ['offset' => $next] : null);
    }

    public function test(ProspectSource $source): ConnectorTestResult
    {
        $errors = $this->validateConfig($source->config ?? []);

        if ($errors !== []) {
            return new ConnectorTestResult(false, implode(' ', $errors));
        }

        $urls = self::urls($source->config ?? []);

        try {
            $this->fetcher->validateUrl($urls[0]);
        } catch (FetchException $e) {
            return new ConnectorTestResult(false, $e->getMessage());
        }

        return new ConnectorTestResult(true, (string) __('growth.sources.test.website_ok', ['count' => count($urls)]), array_slice($urls, 0, 5));
    }

    public function validateConfig(array $config): array
    {
        $urls = self::urls($config);

        if ($urls === []) {
            return [(string) __('growth.sources.errors.no_urls')];
        }

        $errors = [];

        foreach ($urls as $url) {
            if (! preg_match('#^https?://[^\s/]+\.[^\s/]+#i', $url)) {
                $errors[] = (string) __('growth.sources.errors.bad_url', ['url' => mb_substr($url, 0, 80)]);
            }
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<int, string>
     */
    public static function urls(array $config): array
    {
        $urls = $config['urls'] ?? [];
        $urls = is_string($urls) ? preg_split('/[\s,;]+/', $urls) : $urls;
        $out = [];

        foreach (is_array($urls) ? $urls : [] as $url) {
            $url = is_array($url) ? ($url['url'] ?? '') : $url;
            $url = trim((string) $url);

            if ($url === '') {
                continue;
            }

            $out[] = preg_match('#^https?://#i', $url) ? $url : 'https://'.$url;
        }

        return array_values(array_unique($out));
    }
}
