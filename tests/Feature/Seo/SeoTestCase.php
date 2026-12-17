<?php

namespace Tests\Feature\Seo;

use Database\Seeders\BaseDataSeeder;
use Database\Seeders\InitialContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

abstract class SeoTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['app.url' => 'https://plasticandglass.test']);
        url()->forceRootUrl('https://plasticandglass.test');
        url()->forceScheme('https');
        Cache::flush();
        $this->seed(BaseDataSeeder::class);
    }

    /** Seeds the real launch content (without the slow photo import). */
    protected function seedContent(): void
    {
        InitialContentSeeder::$withMedia = false;

        try {
            $this->seed(InitialContentSeeder::class);
        } finally {
            InitialContentSeeder::$withMedia = true;
        }

        Cache::flush();
    }

    /**
     * Every JSON-LD node printed on the page, keyed by nothing (list).
     *
     * @return list<array<string, mixed>>
     */
    protected function jsonLd(TestResponse|string $response): array
    {
        $html = is_string($response) ? $response : (string) $response->getContent();
        preg_match_all('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $matches);
        $nodes = [];

        foreach ($matches[1] as $json) {
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
            $this->assertSame('https://schema.org', $data['@context'] ?? null);

            foreach ($data['@graph'] ?? [$data] as $node) {
                $nodes[] = $node;
            }
        }

        return $nodes;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function node(TestResponse|string $response, string $type): ?array
    {
        foreach ($this->jsonLd($response) as $node) {
            if (in_array($type, (array) ($node['@type'] ?? []), true)) {
                return $node;
            }
        }

        return null;
    }

    protected function meta(TestResponse|string $response, string $name): ?string
    {
        $html = is_string($response) ? $response : (string) $response->getContent();

        return preg_match('#<meta (?:name|property)="'.preg_quote($name, '#').'" content="([^"]*)"#', $html, $m)
            ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5)
            : null;
    }

    protected function canonical(TestResponse|string $response): ?string
    {
        $html = is_string($response) ? $response : (string) $response->getContent();

        return preg_match('#<link rel="canonical" href="([^"]*)"#', $html, $m) ? html_entity_decode($m[1]) : null;
    }

    protected function title(TestResponse|string $response): ?string
    {
        $html = is_string($response) ? $response : (string) $response->getContent();

        return preg_match('#<title>(.*?)</title>#s', $html, $m) ? html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5) : null;
    }
}
