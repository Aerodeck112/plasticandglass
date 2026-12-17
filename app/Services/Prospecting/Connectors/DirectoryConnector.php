<?php

namespace App\Services\Prospecting\Connectors;

use App\Enums\ProspectSourceType;
use App\Models\ProspectSource;
use App\Services\Prospecting\Http\FetchException;
use App\Services\Prospecting\Http\RobotsDisallowedException;
use App\Services\Prospecting\Http\SafeHttpFetcher;
use App\Services\Prospecting\ProspectCandidate;
use App\Services\Prospecting\Support\SimpleSelector;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Public list pages chosen by the admin (e.g. a chamber of commerce member list the company is allowed to use).
 * Nothing is hard-coded: the admin supplies the page URLs and how to find the company name + link on them.
 * robots.txt is always obeyed.
 *
 * config: {
 *   pages: string[], mode: "selectors"|"regex",
 *   item_selector, name_selector, link_selector, locality_selector   (mode selectors; simple CSS: tag, .class, #id, [attr], descendant, >)
 *   item_regex  (mode regex; named groups (?<name>…) and optionally (?<link>…), (?<locality>…))
 *   default_locality, default_county, default_industry
 * }
 */
class DirectoryConnector implements ProspectSourceConnector
{
    public function __construct(protected SafeHttpFetcher $fetcher) {}

    public function type(): ProspectSourceType
    {
        return ProspectSourceType::Directory;
    }

    public function discover(ProspectSource $source, ?array $cursor, int $limit): DiscoveryBatch
    {
        $config = $source->config ?? [];
        $pages = WebsiteConnector::urls(['urls' => $config['pages'] ?? []]);
        $index = (int) ($cursor['page'] ?? 0);

        if ($this->validateConfig($config) !== [] || ! isset($pages[$index])) {
            return new DiscoveryBatch;
        }

        $url = $pages[$index];
        $next = isset($pages[$index + 1]) ? ['page' => $index + 1] : null;

        try {
            $result = $this->fetcher->fetch($url);
        } catch (RobotsDisallowedException $e) {
            return new DiscoveryBatch([], $next, [$e->getMessage()]);
        }

        if (! $result->ok() || ! $result->isHtml()) {
            return new DiscoveryBatch([], $next, [(string) __('growth.sources.errors.page_unavailable', ['url' => $url, 'status' => $result->status])]);
        }

        $candidates = [];

        foreach (array_slice($this->parse($result->body, $result->url, $config), 0, max(1, $limit)) as $row) {
            $link = $row['link'] ?? null;
            $isExternal = $link && parse_url($link, PHP_URL_HOST) !== parse_url($result->url, PHP_URL_HOST);

            $candidates[] = new ProspectCandidate([
                'company_name' => $row['name'],
                'website' => $isExternal ? $link : null,
                'locality' => $row['locality'] ?? ($config['default_locality'] ?? null),
                'county' => $config['default_county'] ?? null,
                'industry' => $config['default_industry'] ?? null,
            ], $source->key, $result->url);
        }

        return new DiscoveryBatch($candidates, $next);
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<int, array{name: string, link: ?string, locality: ?string}>
     */
    public function parse(string $html, string $baseUrl, array $config): array
    {
        $rows = ($config['mode'] ?? 'selectors') === 'regex'
            ? $this->parseRegex($html, $config)
            : $this->parseSelectors($html, $config);

        $out = [];

        foreach ($rows as $row) {
            $name = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($row['name'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');

            if (mb_strlen($name) < 2 || mb_strlen($name) > 200) {
                continue;
            }

            $out[mb_strtolower($name)] = [
                'name' => $name,
                'link' => $this->absolute($row['link'] ?? null, $baseUrl),
                'locality' => filled($row['locality'] ?? null) ? trim(strip_tags((string) $row['locality'])) : null,
            ];
        }

        return array_values($out);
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

        if (WebsiteConnector::urls(['urls' => $config['pages'] ?? []]) === []) {
            $errors[] = (string) __('growth.sources.errors.no_pages');
        }

        if (($config['mode'] ?? 'selectors') === 'regex') {
            $regex = (string) ($config['item_regex'] ?? '');

            if ($regex === '' || @preg_match($regex, '') === false || ! str_contains($regex, '(?<name>')) {
                $errors[] = (string) __('growth.sources.errors.bad_regex');
            }
        } elseif (blank($config['item_selector'] ?? null) || blank($config['name_selector'] ?? null)) {
            $errors[] = (string) __('growth.sources.errors.no_selectors');
        } else {
            foreach (['item_selector', 'name_selector', 'link_selector', 'locality_selector'] as $key) {
                if (filled($config[$key] ?? null) && SimpleSelector::toXPath((string) $config[$key]) === null) {
                    $errors[] = (string) __('growth.sources.errors.bad_selector', ['selector' => $config[$key]]);
                }
            }
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<int, array{name: ?string, link: ?string, locality: ?string}>
     */
    protected function parseSelectors(string $html, array $config): array
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($dom);
        $itemXPath = SimpleSelector::toXPath((string) $config['item_selector']);
        $nameXPath = SimpleSelector::toXPath((string) $config['name_selector'], true);
        $linkXPath = filled($config['link_selector'] ?? null) ? SimpleSelector::toXPath((string) $config['link_selector'], true) : null;
        $localityXPath = filled($config['locality_selector'] ?? null) ? SimpleSelector::toXPath((string) $config['locality_selector'], true) : null;

        if ($itemXPath === null || $nameXPath === null) {
            return [];
        }

        $rows = [];

        foreach ($xpath->query($itemXPath) ?: [] as $item) {
            $nameNode = $xpath->query($nameXPath, $item)?->item(0);

            if (! $nameNode) {
                continue;
            }

            $linkNode = $linkXPath ? $xpath->query($linkXPath, $item)?->item(0) : $nameNode;
            $link = null;

            if ($linkNode instanceof DOMElement) {
                $anchor = $linkNode->tagName === 'a' ? $linkNode : ($xpath->query('.//a[@href]', $linkNode)?->item(0) ?: null);
                $link = $anchor instanceof DOMElement ? $anchor->getAttribute('href') : null;
            }

            $rows[] = [
                'name' => $nameNode->textContent,
                'link' => $link,
                'locality' => $localityXPath ? $xpath->query($localityXPath, $item)?->item(0)?->textContent : null,
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<int, array{name: ?string, link: ?string, locality: ?string}>
     */
    protected function parseRegex(string $html, array $config): array
    {
        $rows = [];

        if (@preg_match_all((string) $config['item_regex'], $html, $matches, PREG_SET_ORDER) === false) {
            return [];
        }

        foreach (array_slice($matches, 0, 500) as $match) {
            $rows[] = ['name' => $match['name'] ?? null, 'link' => $match['link'] ?? null, 'locality' => $match['locality'] ?? null];
        }

        return $rows;
    }

    protected function absolute(?string $href, string $baseUrl): ?string
    {
        $href = trim((string) $href);

        if ($href === '' || preg_match('/^(mailto|tel|javascript|data):/i', $href) || $href[0] === '#') {
            return null;
        }

        if (preg_match('#^https?://#i', $href)) {
            return $href;
        }

        $base = parse_url($baseUrl);
        $origin = ($base['scheme'] ?? 'https').'://'.($base['host'] ?? '');

        if (str_starts_with($href, '//')) {
            return ($base['scheme'] ?? 'https').':'.$href;
        }

        return str_starts_with($href, '/') ? $origin.$href : $origin.(preg_replace('#/[^/]*$#', '/', $base['path'] ?? '/') ?: '/').$href;
    }
}
