<?php

namespace Tests\Feature\Content;

use Tests\Feature\Seo\SeoTestCase;

/**
 * Crawler-style audit of the seeded public site: starts from the sitemap + the navigation, follows every internal
 * link and checks each HTML page for the on-page SEO basics. Routes that do not exist are skipped, not failed.
 */
class PublicSiteCrawlTest extends SeoTestCase
{
    /** Pages that are intentionally noindex / functional and exempt from title/description length + uniqueness. */
    private const FUNCTIONAL = ['/cerere-oferta', '/programari', '/reparatii-prin-asigurare/solicitare', '/gdpr/cerere', '/solicitare-trimisa'];

    public function test_every_public_page_passes_the_on_page_audit(): void
    {
        $this->seedContent();
        $base = 'https://plasticandglass.test';

        $queue = ['/'];
        foreach (['/sitemap-pages.xml', '/sitemap-services.xml', '/sitemap-posts.xml', '/sitemap-portfolio.xml'] as $sitemap) {
            $response = $this->get($sitemap);
            if ($response->getStatusCode() !== 200) {
                continue;
            }
            preg_match_all('#<loc>([^<]+)</loc>#', (string) $response->getContent(), $m);
            foreach ($m[1] as $loc) {
                $queue[] = (string) (parse_url(html_entity_decode($loc), PHP_URL_PATH) ?: '/');
            }
        }

        $seen = [];
        $titles = [];
        $descriptions = [];
        $problems = [];
        $skipped = [];
        $linkedFrom = [];

        while ($queue !== []) {
            $path = array_shift($queue);
            if (isset($seen[$path]) || count($seen) > 200) {
                continue;
            }
            $seen[$path] = true;

            $response = $this->get($path);
            $status = $response->getStatusCode();

            if (in_array($status, [301, 302, 307, 308], true)) {
                $target = (string) (parse_url((string) $response->headers->get('Location'), PHP_URL_PATH) ?: '/');
                $queue[] = $target;
                $linkedFrom[$target] ??= $path;
                continue;
            }

            if ($status !== 200) {
                $problems[] = "{$path}: HTTP {$status}".(isset($linkedFrom[$path]) ? " (linked from {$linkedFrom[$path]})" : '');
                continue;
            }

            if (! str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
                continue;
            }

            $html = (string) $response->getContent();
            $functional = in_array($path, self::FUNCTIONAL, true);

            // Exactly one H1.
            $h1 = preg_match_all('#<h1[\s>]#i', $html);
            if ($h1 !== 1 && $functional) {
                $skipped[] = "{$path}: {$h1} <h1> elements (page owned by another module)";
            } elseif ($h1 !== 1) {
                $problems[] = "{$path}: {$h1} <h1> elements";
            }

            // Title + description.
            if (preg_match_all('#<title>#', $html) !== 1) {
                $problems[] = "{$path}: title element missing or duplicated";
            }
            $title = (string) $this->title($html);
            $description = (string) $this->meta($html, 'description');
            $robots = (string) $this->meta($html, 'robots');
            $indexable = ! str_contains($robots, 'noindex');

            if ($indexable && ! $functional) {
                $length = mb_strlen($title);
                if ($length < 30 || $length > 60) {
                    $problems[] = "{$path}: title length {$length} ({$title})";
                }
                $length = mb_strlen($description);
                if ($length < 70 || $length > 160) {
                    $problems[] = "{$path}: description length {$length}";
                }
                if (isset($titles[$title])) {
                    $problems[] = "{$path}: title duplicated with {$titles[$title]}";
                }
                if (isset($descriptions[$description])) {
                    $problems[] = "{$path}: description duplicated with {$descriptions[$description]}";
                }
                $titles[$title] = $path;
                $descriptions[$description] = $path;

                // Self-referential canonical.
                $expected = $base.($path === '/' ? '/' : $path);
                if ($this->canonical($html) !== $expected) {
                    $problems[] = "{$path}: canonical is ".var_export($this->canonical($html), true);
                }
            }

            // JSON-LD parses and FAQ data matches visible text.
            try {
                $nodes = $this->jsonLd($html);
                $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);
                foreach ($nodes as $node) {
                    if (empty($node['@type'])) {
                        $problems[] = "{$path}: JSON-LD node without @type";
                    }
                    if (($node['@type'] ?? null) === 'FAQPage') {
                        foreach ($node['mainEntity'] as $question) {
                            if (! str_contains($text, $question['name'])) {
                                $problems[] = "{$path}: FAQ schema question not visible: {$question['name']}";
                            }
                        }
                    }
                    if (isset($node['aggregateRating']) || isset($node['review'])) {
                        $problems[] = "{$path}: rating/review markup without verified testimonials";
                    }
                }
                if ($indexable && ! $functional && $nodes === []) {
                    $problems[] = "{$path}: no JSON-LD";
                }
            } catch (\JsonException $exception) {
                $problems[] = "{$path}: invalid JSON-LD ({$exception->getMessage()})";
            }

            // Images need an alt attribute (empty alt is allowed for decorative images).
            preg_match_all('#<img\b[^>]*>#i', $html, $images);
            foreach ($images[0] as $img) {
                if (! preg_match('#\salt="#', $img)) {
                    $problems[] = "{$path}: image without alt: ".mb_substr($img, 0, 120);
                }
            }

            // Follow internal links.
            preg_match_all('#<a\b[^>]*\shref="([^"]+)"#i', $html, $links);
            foreach ($links[1] as $href) {
                $href = html_entity_decode($href);
                if (str_starts_with($href, $base)) {
                    $href = substr($href, strlen($base)) ?: '/';
                }
                if (! str_starts_with($href, '/') || str_starts_with($href, '//')) {
                    continue; // external, mailto:, tel:, #anchor
                }
                $target = (string) (parse_url($href, PHP_URL_PATH) ?: '/');
                if (preg_match('#^/(admin|storage|build|img|fonts|portal|oferta|pg|api)(/|$)#', $target) || preg_match('#\.(xml|txt|pdf|jpg|png|webp|webmanifest)$#', $target)) {
                    continue;
                }
                $linkedFrom[$target] ??= $path;
                $queue[] = $target;
            }
        }

        // Routes owned by other modules may be absent in a partial checkout: report them as skipped, not as failures.
        foreach ($problems as $index => $problem) {
            if (preg_match('#^(/[^:]*): HTTP 404#', $problem, $m) && in_array($m[1], self::FUNCTIONAL, true)) {
                $skipped[] = $problem;
                unset($problems[$index]);
            }
        }

        $this->assertGreaterThanOrEqual(25, count($seen), 'the crawl must reach the whole seeded site');
        $this->assertSame([], array_values($problems), implode("\n", $problems));

        foreach (['/', '/servicii', '/servicii/tinichigerie-auto', '/despre-noi', '/reparatii-prin-asigurare', '/dosare-de-dauna',
            '/solutii-pentru-companii', '/flote-auto', '/intrebari-frecvente', '/contact', '/politica-de-confidentialitate',
            '/politica-cookies', '/termeni-si-conditii', '/drepturile-tale-gdpr'] as $required) {
            $this->assertArrayHasKey($required, $seen, "{$required} was not reached by the crawl");
        }

        if ($skipped !== []) {
            fwrite(STDERR, "\n[crawl] skipped / other modules:\n  ".implode("\n  ", $skipped)."\n");
        }
    }
}
