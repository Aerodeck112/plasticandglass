<?php

namespace App\Services\Seo\Schema;

/**
 * Safe serialisation of JSON-LD for inline <script type="application/ld+json"> blocks.
 */
final class JsonLd
{
    /**
     * Wrap nodes in a single @graph document.
     *
     * @param  array<int, JsonLdNode|array<string, mixed>>  $nodes
     * @return array<string, mixed>|null null when there is nothing to emit
     */
    public static function graph(array $nodes): ?array
    {
        $graph = [];

        foreach ($nodes as $node) {
            $node = $node instanceof JsonLdNode ? ($node->isEmpty() ? null : $node->toArray()) : $node;

            if (is_array($node) && $node !== []) {
                $graph[] = $node;
            }
        }

        return $graph === [] ? null : ['@context' => 'https://schema.org', '@graph' => $graph];
    }

    /**
     * JSON that cannot break out of a <script> element: "<", ">", "&", "'" and '"' inside strings are emitted as
     * \uXXXX escapes (so "</script>" and "<!--" can never appear), invalid UTF-8 is substituted instead of failing.
     *
     * @param  array<string, mixed>  $data
     */
    public static function encode(array $data): string
    {
        return (string) json_encode(
            $data,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
        );
    }

    /**
     * Plain text for schema properties: no tags, entities decoded, whitespace collapsed.
     */
    public static function text(?string $html, ?int $limit = null): ?string
    {
        $text = html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</li>'], ' ', (string) $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if ($text === '') {
            return null;
        }

        return $limit !== null && mb_strlen($text) > $limit ? rtrim(mb_substr($text, 0, $limit - 1)).'…' : $text;
    }
}
