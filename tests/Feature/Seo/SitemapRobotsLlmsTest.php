<?php

namespace Tests\Feature\Seo;

use App\Models\Page;
use App\Models\Service;
use App\Support\Settings;

class SitemapRobotsLlmsTest extends SeoTestCase
{
    public function test_sitemap_index_lists_only_sections_with_content(): void
    {
        $this->seedContent();

        $response = $this->get('/sitemap.xml')->assertOk();
        $this->assertStringContainsString('xml', (string) $response->headers->get('Content-Type'));
        $xml = simplexml_load_string((string) $response->getContent());
        $this->assertNotFalse($xml);

        $locs = array_map('strval', iterator_to_array($xml->sitemap, false) ? array_map(fn ($s) => $s->loc, iterator_to_array($xml->sitemap, false)) : []);

        $this->assertContains('https://plasticandglass.test/sitemap-pages.xml', $locs);
        $this->assertContains('https://plasticandglass.test/sitemap-services.xml', $locs);
        // All launch articles are drafts and no photos were imported in this test: no empty sitemaps.
        $this->assertNotContains('https://plasticandglass.test/sitemap-posts.xml', $locs);
    }

    public function test_services_sitemap_contains_published_services_with_lastmod_only(): void
    {
        $this->seedContent();

        $body = (string) $this->get('/sitemap-services.xml')->assertOk()->getContent();
        $xml = simplexml_load_string($body);
        $urls = [];

        foreach ($xml->url as $url) {
            $urls[(string) $url->loc] = (string) $url->lastmod;
        }

        $this->assertArrayHasKey('https://plasticandglass.test/servicii/tinichigerie-auto', $urls);
        $this->assertNotEmpty($urls['https://plasticandglass.test/servicii/tinichigerie-auto']);
        $this->assertArrayNotHasKey('https://plasticandglass.test/servicii/climatizare-auto', $urls, 'unpublished drafts stay out');
        $this->assertCount(10, $urls);
    }

    public function test_pages_sitemap_has_static_and_cms_pages_but_no_noindex_or_unpublished_pages(): void
    {
        $this->seedContent();
        Page::query()->where('slug', 'flote-auto')->update(['robots' => 'noindex,follow']);
        Page::query()->where('slug', 'dosare-de-dauna')->update(['is_published' => false]);

        $body = (string) $this->get('/sitemap-pages.xml')->assertOk()->getContent();

        foreach (['/', '/servicii', '/contact', '/despre-noi', '/politica-de-confidentialitate', '/intrebari-frecvente'] as $path) {
            $this->assertStringContainsString('<loc>https://plasticandglass.test'.($path === '/' ? '/' : $path).'</loc>', $body, $path);
        }

        $this->assertStringNotContainsString('/flote-auto<', $body);
        $this->assertStringNotContainsString('/dosare-de-dauna<', $body);
        $this->assertStringNotContainsString('/admin', $body);
        $this->assertStringNotContainsString('/solicitare-trimisa', $body);
    }

    public function test_sitemap_cache_is_busted_when_content_is_saved(): void
    {
        $this->seedContent();
        $this->assertStringNotContainsString('/servicii/climatizare-auto', (string) $this->get('/sitemap-services.xml')->getContent());

        Service::query()->where('slug', 'climatizare-auto')->firstOrFail()->update(['is_published' => true]);

        $this->assertStringContainsString('/servicii/climatizare-auto', (string) $this->get('/sitemap-services.xml')->getContent());
    }

    public function test_unknown_sitemap_section_is_404(): void
    {
        $this->get('/sitemap-users.xml')->assertNotFound();
    }

    public function test_robots_txt_blocks_private_areas_and_points_to_the_sitemap(): void
    {
        $body = (string) $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->getContent();

        $this->assertStringContainsString('User-agent: *', $body);

        foreach (['/admin', '/install', '/portal', '/oferta', '/api/', '/pg/'] as $path) {
            $this->assertStringContainsString('Disallow: '.$path, $body);
        }

        $this->assertStringNotContainsString("Disallow: /\n", $body);
        $this->assertStringContainsString('Sitemap: https://plasticandglass.test/sitemap.xml', $body);
    }

    public function test_llms_txt_summarises_published_content_and_can_be_switched_off(): void
    {
        $this->seedContent();

        $body = (string) $this->get('/llms.txt')->assertOk()->getContent();

        $this->assertStringStartsWith('# Plastic and Glass', $body);
        $this->assertStringContainsString('https://plasticandglass.test/servicii/reparatii-parbrize', $body);
        $this->assertStringContainsString('Târgu Mureș', $body);
        $this->assertStringNotContainsString('climatizare-auto', $body);
        $this->assertStringNotContainsString('/blog/', $body, 'draft articles are not advertised');

        app(Settings::class)->set('seo.llms_txt_enabled', false);
        $this->get('/llms.txt')->assertNotFound();
    }
}
