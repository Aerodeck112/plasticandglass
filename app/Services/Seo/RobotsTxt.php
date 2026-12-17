<?php

namespace App\Services\Seo;

/**
 * Dynamic robots.txt. Staging switch (`seo.discourage_indexing`) → everything disallowed.
 *
 * IMPORTANT (deployment): a physical public/robots.txt takes precedence over this route on Apache/LiteSpeed,
 * so the release package must not ship that file.
 */
class RobotsTxt
{
    /** Private areas, token pages and first-party tracking endpoints. */
    public const DISALLOW = ['/admin', '/install', '/portal', '/oferta', '/api/', '/pg/', '/livewire/', '/dezabonare', '/*?preview='];

    public function __construct(protected SeoService $seo) {}

    public function render(): string
    {
        if ($this->seo->indexingDiscouraged()) {
            return "# Indexarea este dezactivată (mediu de test) – Setări → SEO.\nUser-agent: *\nDisallow: /\n";
        }

        $lines = ['User-agent: *'];

        foreach (self::DISALLOW as $path) {
            $lines[] = 'Disallow: '.$path;
        }

        foreach ((array) settings('seo.robots_extra_disallow', []) as $path) {
            $path = trim((string) $path);

            if (preg_match('#^/[\w\-./*?=$]*$#', $path)) {
                $lines[] = 'Disallow: '.$path;
            }
        }

        $lines[] = 'Allow: /';
        $lines[] = '';
        $lines[] = 'Sitemap: '.SeoUrls::absolute('/sitemap.xml');

        return implode("\n", $lines)."\n";
    }
}
