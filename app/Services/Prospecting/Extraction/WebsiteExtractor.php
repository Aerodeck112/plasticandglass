<?php

namespace App\Services\Prospecting\Extraction;

use App\Services\Prospecting\IndustryCatalog;
use App\Services\Prospecting\Support\TextNormalizer;
use DOMDocument;
use DOMXPath;

/**
 * Pure HTML → company-level facts extraction (no network). Personal e-mail addresses are counted but never returned.
 */
class WebsiteExtractor
{
    /** Phrases that indicate the company operates / handles vehicles. */
    public const VEHICLE_PHRASES = [
        'flota', 'flote', 'livrare', 'livrari', 'transport', 'curierat', 'rent a car', 'rent-a-car', 'leasing', 'parc auto',
        'autoutilitare', 'autovehicule', 'camioane', 'masini de serviciu', 'inchirieri auto', 'soferi',
    ];

    public function __construct(protected EmailClassifier $emails) {}

    /**
     * @param  array<int, string>  $knownLocalities  localities to look for (targets from settings)
     * @return array{
     *     title: ?string, company_name: ?string, description: ?string, emails: array<int, string>, rejected_emails: int,
     *     phones: array<int, string>, localities: array<int, string>, industry: array{category: ?string, matches: array<string, array<int, string>>},
     *     vehicle_evidence: array<int, array{phrase: string, snippet: string}>, links: array<int, array{url: string, text: string}>
     * }
     */
    public function extract(string $html, string $baseUrl, array $knownLocalities = []): array
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($dom);

        $title = $this->clean($xpath->evaluate('string(//title)'));
        $siteName = $this->clean($xpath->evaluate('string(//meta[@property="og:site_name"]/@content)'));
        $description = $this->clean($xpath->evaluate('string(//meta[@name="description"]/@content)'));

        $links = [];
        $mailto = [];
        $tel = [];

        foreach ($xpath->query('//a[@href]') ?: [] as $a) {
            $href = trim($a->getAttribute('href'));

            if (stripos($href, 'mailto:') === 0) {
                $mailto[] = urldecode(explode('?', substr($href, 7))[0]);
            } elseif (stripos($href, 'tel:') === 0) {
                $tel[] = substr($href, 4);
            } elseif ($absolute = $this->absoluteUrl($href, $baseUrl)) {
                $links[] = ['url' => $absolute, 'text' => $this->clean($a->textContent)];
            }
        }

        foreach ($xpath->query('//script|//style|//noscript|//svg|//template') ?: [] as $node) {
            $node->parentNode?->removeChild($node);
        }

        // Tags become spaces so that adjacent elements never glue words together ("…</h1><p>contact@…").
        $text = $this->clean(strip_tags(str_replace('<', ' <', (string) $dom->saveHTML())));

        preg_match_all('/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', $text, $found);
        $filtered = $this->emails->filterGeneric(array_merge($mailto, $found[0] ?? []));

        $phones = [];

        preg_match_all('/(?<![\d\w])(?:\+40|0040|0)\s?[237]\d(?:[\s.\-]?\d){7}(?!\d)/', $text, $phoneMatches);

        foreach (array_merge($tel, $phoneMatches[0] ?? []) as $raw) {
            if ($phone = $this->normalizePhone($raw)) {
                $phones[$phone] = $phone;
            }
        }

        $plain = ' '.TextNormalizer::plain($text).' ';
        $localities = [];

        foreach ($knownLocalities as $locality) {
            $key = TextNormalizer::plain($locality);
            $alt = str_replace('targu ', 'tg ', $key);

            if ($key !== '' && (str_contains($plain, ' '.$key.' ') || ($alt !== $key && str_contains($plain, ' '.$alt.' ')))) {
                $localities[] = $locality;
            }
        }

        return [
            'title' => $title ?: null,
            'company_name' => ($siteName ?: $this->nameFromTitle($title)) ?: null,
            'description' => $description ?: null,
            'emails' => $filtered['generic'],
            'rejected_emails' => $filtered['rejected'],
            'phones' => array_values($phones),
            'localities' => $localities,
            'industry' => IndustryCatalog::classify($text, $title.' '.$description),
            'vehicle_evidence' => $this->vehicleEvidence($text),
            'links' => $links,
        ];
    }

    /**
     * Same-host links that look like a contact / about page (max $limit).
     *
     * @param  array<int, array{url: string, text: string}>  $links
     * @return array<int, string>
     */
    public function contactLinks(array $links, string $baseUrl, int $limit = 2): array
    {
        $host = parse_url($baseUrl, PHP_URL_HOST);
        $picked = [];

        foreach (['contact', 'despre', 'about', 'cine-suntem', 'companie'] as $needle) {
            foreach ($links as $link) {
                $haystack = TextNormalizer::plain($link['url'].' '.$link['text']);

                if (parse_url($link['url'], PHP_URL_HOST) === $host
                    && str_contains(str_replace(' ', '-', $haystack), $needle)
                    && rtrim($link['url'], '/') !== rtrim($baseUrl, '/')
                    && ! preg_match('/\.(pdf|jpe?g|png|zip|docx?)$/i', $link['url'])) {
                    $picked[strtok($link['url'], '#')] = true;
                }

                if (count($picked) >= $limit) {
                    break 2;
                }
            }
        }

        return array_keys($picked);
    }

    /**
     * @return array<int, array{phrase: string, snippet: string}>
     */
    protected function vehicleEvidence(string $text): array
    {
        $evidence = [];
        $ascii = TextNormalizer::plain($text);

        foreach (self::VEHICLE_PHRASES as $phrase) {
            if (! preg_match('/(?<![a-z0-9])'.preg_quote($phrase, '/').'(?![a-z0-9])/', $ascii, $m, PREG_OFFSET_CAPTURE)) {
                continue;
            }

            $start = max(0, $m[0][1] - 70);
            $snippet = trim(substr($ascii, $start, strlen($phrase) + 140));
            $evidence[] = ['phrase' => $phrase, 'snippet' => '…'.$snippet.'…'];

            if (count($evidence) >= 6) {
                break;
            }
        }

        return $evidence;
    }

    protected function nameFromTitle(string $title): string
    {
        $parts = preg_split('/\s+[|\-–—·:]\s+/u', $title) ?: [];
        $parts = array_values(array_filter(array_map('trim', $parts)));

        if ($parts === []) {
            return '';
        }

        // Prefer the shortest meaningful segment – usually the brand ("Acasă | Firma SRL").
        usort($parts, fn ($a, $b) => mb_strlen($a) <=> mb_strlen($b));

        foreach ($parts as $part) {
            if (mb_strlen($part) >= 3 && ! in_array(TextNormalizer::plain($part), ['acasa', 'home', 'prima pagina', 'contact'], true)) {
                return mb_substr($part, 0, 120);
            }
        }

        return mb_substr($parts[0], 0, 120);
    }

    protected function normalizePhone(string $raw): ?string
    {
        $digits = preg_replace('/[^\d+]/', '', $raw) ?? '';
        $digits = preg_replace('/^(\+40|0040)/', '0', $digits) ?? '';

        return preg_match('/^0[237]\d{8}$/', $digits) ? $digits : null;
    }

    protected function absoluteUrl(string $href, string $baseUrl): ?string
    {
        if ($href === '' || $href[0] === '#' || preg_match('/^(javascript|data|ftp|file):/i', $href)) {
            return null;
        }

        if (preg_match('#^https?://#i', $href)) {
            return $href;
        }

        $base = parse_url($baseUrl);

        if (empty($base['scheme']) || empty($base['host'])) {
            return null;
        }

        $origin = $base['scheme'].'://'.$base['host'];

        if (str_starts_with($href, '//')) {
            return $base['scheme'].':'.$href;
        }

        if (str_starts_with($href, '/')) {
            return $origin.$href;
        }

        if (preg_match('/^[a-z][a-z0-9+.\-]*:/i', $href)) {
            return null;
        }

        $dir = preg_replace('#/[^/]*$#', '/', $base['path'] ?? '/') ?: '/';

        return $origin.$dir.$href;
    }

    protected function clean(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
    }
}
