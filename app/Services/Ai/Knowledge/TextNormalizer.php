<?php

namespace App\Services\Ai\Knowledge;

/**
 * Romanian-aware text normalisation for the dependency-free keyword search:
 * lower-case, diacritics-insensitive, stop-words removed, light suffix stripping.
 */
class TextNormalizer
{
    public const STOP_WORDS = [
        'a', 'ai', 'al', 'ale', 'am', 'ar', 'are', 'as', 'asa', 'asta', 'au', 'acest', 'aceasta', 'aceste', 'acesti', 'acel', 'acea',
        'ca', 'care', 'cat', 'cate', 'ce', 'cel', 'cei', 'cele', 'cea', 'cum', 'cand', 'cu', 'ci', 'chiar', 'cine', 'catre',
        'da', 'dar', 'daca', 'de', 'deci', 'decat', 'din', 'dintre', 'despre', 'doar', 'dupa', 'des', 'deja',
        'e', 'ea', 'ei', 'el', 'ele', 'este', 'eu', 'esti', 'eram', 'era',
        'fara', 'fi', 'fie', 'fiind', 'fost', 'foarte', 'face', 'fac',
        'iar', 'il', 'imi', 'in', 'intr', 'intre', 'isi', 'iti', 'ii', 'insa',
        'la', 'le', 'li', 'lor', 'lui', 'l',
        'ma', 'mai', 'mea', 'mei', 'mele', 'meu', 'mi', 'mie', 'mult', 'multa', 'multe',
        'ne', 'nici', 'nu', 'noi', 'nostru', 'noastra',
        'o', 'or', 'ori', 'pe', 'pentru', 'peste', 'prin', 'poate', 'pot', 'poti', 'putem', 'puteti',
        's', 'sa', 'sau', 'se', 'si', 'sunt', 'suntem', 'sunteti', 'spre', 'sub', 'sus', 'sau',
        'ta', 'te', 'ti', 'tine', 'toate', 'tot', 'toti', 'tu', 'tau',
        'un', 'una', 'unei', 'unui', 'unor', 'unde', 'unul',
        'va', 'vi', 'voi', 'vom', 'vor', 'vreau', 'vrea', 'vrem', 'as', 'avea', 'avem', 'aveti', 'aici', 'acolo', 'atunci',
        'buna', 'ziua', 'salut', 'multumesc', 'rog', 'the', 'and', 'for', 'is', 'of', 'to', 'in', 'on',
    ];

    /** Suffixes removed (longest first) from words longer than 4 letters – a deliberately light stemmer. */
    public const SUFFIXES = ['urilor', 'ilor', 'elor', 'ului', 'urile', 'ele', 'ile', 'uri', 'lor', 'ul', 'ii', 'ei', 'le', 'a', 'e', 'i', 'u'];

    /**
     * Lower-case and strip Romanian diacritics (both comma-below and legacy cedilla forms).
     */
    public function fold(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');

        return strtr($text, [
            'ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't',
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ë' => 'e', 'í' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ö' => 'o', 'ő' => 'o', 'ú' => 'u', 'ü' => 'u', 'ű' => 'u',
        ]);
    }

    /**
     * @return array<int, string> normalised terms (stop-words removed, stemmed)
     */
    public function terms(string $text): array
    {
        $words = preg_split('/[^a-z0-9]+/', $this->fold($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $terms = [];

        foreach ($words as $word) {
            if (strlen($word) < 2 || in_array($word, self::STOP_WORDS, true)) {
                continue;
            }

            $terms[] = $this->stem($word);
        }

        return $terms;
    }

    public function stem(string $word): string
    {
        if (strlen($word) <= 4 || ctype_digit($word)) {
            return $word;
        }

        foreach (self::SUFFIXES as $suffix) {
            if (str_ends_with($word, $suffix) && strlen($word) - strlen($suffix) >= 4) {
                return substr($word, 0, -strlen($suffix));
            }
        }

        return $word;
    }

    /**
     * Plain text from HTML / rich content.
     */
    public function plain(?string $html): string
    {
        $text = preg_replace('/<(br|\/p|\/li|\/h[1-6]|\/div)\b[^>]*>/i', "\n", (string) $html);
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t\x{00A0}]+/u', ' ', $text);
        $text = preg_replace('/\n\s*\n\s*/', "\n\n", (string) $text);

        return trim((string) $text);
    }

    /**
     * Rough token estimate for budgeting prompt size (Romanian text ≈ 3.5 characters per token).
     */
    public function estimateTokens(string $text): int
    {
        return (int) ceil(mb_strlen($text) / 3.5);
    }
}
