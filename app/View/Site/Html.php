<?php

namespace App\View\Site;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Output helpers for admin-authored rich text.
 */
class Html
{
    /**
     * Admin-authored HTML made CSP-safe: no scripts, styles, frames, forms, event handlers, inline styles or javascript: URLs.
     * (The site ships a strict CSP – such markup would be blocked by the browser anyway; stripping keeps the output clean.)
     */
    public static function clean(?string $html): HtmlString
    {
        $html = (string) $html;
        if (trim($html) === '') {
            return new HtmlString('');
        }

        // Plain text (no tags) → paragraphs.
        if ($html === strip_tags($html)) {
            $paragraphs = array_filter(array_map('trim', preg_split('/\R{2,}/', $html) ?: []));

            return new HtmlString(implode("\n", array_map(
                fn (string $p) => '<p>'.nl2br(e($p), false).'</p>',
                $paragraphs,
            )));
        }

        $html = preg_replace('#<(script|style|iframe|object|embed|form|template|noscript)\b[^>]*>.*?</\1\s*>#is', '', $html) ?? '';
        $html = preg_replace('#<\/?(script|style|iframe|object|embed|form|input|button|textarea|select|link|meta|base|template|noscript)\b[^>]*>#i', '', $html) ?? '';
        $html = preg_replace('#\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html) ?? '';
        $html = preg_replace('#\s+style\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html) ?? '';
        $html = preg_replace('#\s+(href|src|xlink:href)\s*=\s*("\s*(javascript|data|vbscript):[^"]*"|\'\s*(javascript|data|vbscript):[^\']*\')#i', '', $html) ?? '';

        return new HtmlString($html);
    }

    /**
     * Estimated reading time in minutes (200 words/minute, minimum 1).
     */
    public static function readingMinutes(?string $html): int
    {
        $words = Str::wordCount(strip_tags((string) $html));

        return max(1, (int) ceil($words / 200));
    }

    /**
     * Normalise a JSON list of items to [['title' => …, 'text' => …, 'icon' => …]], dropping entries without a title.
     *
     * @return list<array{title: string, text: ?string, icon: ?string}>
     */
    public static function items(mixed $items): array
    {
        $out = [];
        foreach ((array) $items as $item) {
            if (is_string($item)) {
                $item = ['title' => $item];
            }
            if (! is_array($item)) {
                continue;
            }
            $title = $item['title'] ?? $item['name'] ?? $item['label'] ?? $item['question'] ?? null;
            if (! is_string($title) || trim($title) === '') {
                continue;
            }
            $text = $item['text'] ?? $item['description'] ?? $item['body'] ?? $item['answer'] ?? null;
            $out[] = [
                'title' => trim($title),
                'text' => is_string($text) && trim($text) !== '' ? trim($text) : null,
                'icon' => is_string($item['icon'] ?? null) && $item['icon'] !== '' ? $item['icon'] : null,
            ];
        }

        return $out;
    }

    /**
     * A CTA URL from CMS content: site-relative or https only.
     */
    public static function safeUrl(mixed $url): ?string
    {
        if (! is_string($url) || trim($url) === '') {
            return null;
        }
        $url = trim($url);

        if (preg_match('#^(https?://|mailto:|tel:)#i', $url)) {
            return $url;
        }
        if (str_starts_with($url, '#')) {
            return $url;
        }
        if (str_starts_with($url, '//') || preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) {
            return null;
        }

        return '/'.ltrim($url, '/');
    }
}
