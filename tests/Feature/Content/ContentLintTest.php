<?php

namespace Tests\Feature\Content;

use Database\Seeders\Content\ContentSource;
use Tests\TestCase;

/**
 * Editorial rules of the project applied to every piece of seeded copy (resources/content).
 */
class ContentLintTest extends TestCase
{
    /** Regexes (case-insensitive, unicode) → reason. */
    private const BANNED = [
        '/lorem ipsum/iu' => 'placeholder text',
        '/\[\s*DE COMPLETAT/iu' => 'bracketed placeholder',
        '/\bTODO\b|\bTBD\b/u' => 'placeholder marker',
        '/\{\{(?!(legal_name|brand|cui|reg_com|euid|address|email|phone|site|session_cookie|updated)\}\})/u' => 'unknown token',
        '/\b\d{1,2}\s*\+\s*(de\s+)?ani\b/iu' => 'hard-coded years of experience',
        '/peste\s+\d+\s+(de\s+)?ani/iu' => 'hard-coded years of experience',
        '/cel(e)?\s+mai\s+bun[ăei]?\b|cea\s+mai\s+bună|cei\s+mai\s+buni/iu' => 'superlative',
        '/\bnr\.?\s*1\b|\bnum[ăa]rul\s+1\b|\blider(ul)?\b/iu' => 'ranking claim',
        '/cel\s+mai\s+(mic|ieftin)|cele\s+mai\s+mici\s+pre[țt]uri/iu' => 'price superlative',
        '/100\s*%/u' => 'absolute claim',
        '/accept(are|ul)?\s+garantat|aprobare\s+garantat|dosar\s+aprobat\s+garantat|rezultat(e)?\s+garantat/iu' => 'guaranteed outcome',
        '/repara[țt]ie\s+invizibil|f[ăa]r[ăa]\s+nicio\s+urm[ăa]/iu' => 'invisible repair promise',
        '/partener(i)?\s+(oficial|autorizat|agreat)|service\s+agreat|agrea[țt]i\s+de/iu' => 'insurer partnership claim',
        '/\b(allianz|groupama|omniasig|asirom|euroins|grawe|axeria|hellas|uniqa|signal\s+iduna)\b/iu' => 'insurer name',
        '/\b\d+([.,]\d+)?\s*(lei|ron|eur|euro|€)\b/iu' => 'price',
        '/\bGenerali\b/u' => 'insurer name',
        '/\bgratis\b/iu' => 'tone',
    ];

    public function test_seeded_copy_contains_no_banned_claims(): void
    {
        $problems = [];

        foreach (ContentSource::allText() as $label => $text) {
            foreach (self::BANNED as $pattern => $reason) {
                if (preg_match($pattern, $text, $match)) {
                    $problems[] = "{$label}: {$reason} → “{$match[0]}”";
                }
            }
        }

        $this->assertSame([], $problems, implode("\n", $problems));
    }

    public function test_direct_settlement_is_always_mentioned_conditionally(): void
    {
        foreach (ContentSource::allText() as $label => $text) {
            foreach (preg_split('/\n+/u', strip_tags($text)) as $sentence) {
                if (preg_match('/decontare(a)?\s+direct[ăa]/iu', $sentence)) {
                    $this->assertMatchesRegularExpression(
                        '/în condițiile|în funcție de|condițiile aplicabile|nu se aplică|dacă/iu',
                        $sentence,
                        "{$label}: unconditional direct-settlement claim in paragraph → {$sentence}",
                    );
                }
            }
        }
    }

    public function test_meta_titles_and_descriptions_have_search_friendly_lengths_and_are_unique(): void
    {
        $rows = array_merge(
            ContentSource::load('services'),
            ContentSource::load('pages'),
            ContentSource::load('legal'),
            ContentSource::posts(),
        );

        $titles = [];
        $descriptions = [];

        foreach ($rows as $row) {
            $title = mb_strlen($row['meta_title']);
            $description = mb_strlen($row['meta_description']);
            $this->assertTrue($title >= 30 && $title <= 60, "{$row['slug']}: meta_title has {$title} characters");
            $this->assertTrue($description >= 70 && $description <= 160, "{$row['slug']}: meta_description has {$description} characters");
            $titles[] = $row['meta_title'];
            $descriptions[] = $row['meta_description'];
        }

        $this->assertSame(count($titles), count(array_unique($titles)), 'duplicate meta titles');
        $this->assertSame(count($descriptions), count(array_unique($descriptions)), 'duplicate meta descriptions');
    }

    public function test_internal_links_in_copy_point_to_known_routes_or_seeded_slugs(): void
    {
        $known = ['/', '/servicii', '/blog', '/portofoliu', '/galerie-foto', '/inainte-si-dupa', '/intrebari-frecvente', '/contact',
            '/cerere-oferta', '/programari', '/reparatii-prin-asigurare/solicitare', '/gdpr/cerere'];

        foreach (ContentSource::load('services') as $row) {
            $known[] = '/servicii/'.$row['slug'];
        }
        foreach (array_merge(ContentSource::load('pages'), ContentSource::load('legal')) as $row) {
            $known[] = '/'.$row['slug'];
        }
        foreach (ContentSource::posts() as $row) {
            $known[] = '/blog/'.$row['slug'];
        }

        foreach (ContentSource::allText() as $label => $text) {
            preg_match_all('/href="(\/[^"#?]*)/u', $text, $matches);
            preg_match_all("/_url' => '(\/[^'#?]*)/u", var_export(ContentSource::load('site'), true), $siteUrls);

            foreach (array_merge($matches[1], $label === 'site' ? $siteUrls[1] : []) as $href) {
                $this->assertContains($href, $known, "{$label}: link to unknown path {$href}");
            }
        }
    }
}
