<?php

namespace App\Services\EmailMarketing;

/**
 * Defensive clean-up of staff-authored e-mail HTML: removes active content that has no place in an e-mail
 * (scripts, frames, forms, event handlers, javascript:/data: URLs) and any PHP / Blade syntax.
 */
class HtmlSanitizer
{
    public static function clean(?string $html): string
    {
        $html = (string) $html;

        $html = preg_replace('#<\?(php|=)?.*?(\?>|$)#si', '', $html) ?? '';
        $html = preg_replace('#<(script|iframe|object|embed|form|base|link|meta|noscript)\b[^>]*>.*?</\1\s*>#si', '', $html) ?? '';
        $html = preg_replace('#</?(script|iframe|object|embed|form|input|button|textarea|select|base|link|meta|noscript)\b[^>]*>#si', '', $html) ?? '';
        $html = preg_replace('#\s+on[a-z0-9_\-]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#si', '', $html) ?? '';
        $html = preg_replace('#\b(href|src|action|background)\s*=\s*(["\']?)\s*(javascript|vbscript|data)\s*:[^"\'>\s]*\2#si', '$1="#"', $html) ?? '';
        $html = str_replace(['@php', '@endphp', '{!!', '!!}'], '', $html);

        return $html;
    }

    /**
     * Readable plain-text alternative of an HTML body.
     */
    public static function toText(string $html): string
    {
        $text = preg_replace('#<(style|head|title)\b[^>]*>.*?</\1>#si', '', $html) ?? '';
        $text = preg_replace('#<a\b[^>]*href=(["\'])(https?://[^"\']+)\1[^>]*>(.*?)</a>#si', '$3 ($2)', $text) ?? '';
        $text = preg_replace('#<(br|/p|/div|/h[1-6]|/li|/tr)\b[^>]*>#i', "\n", $text) ?? '';
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+/", ' ', $text) ?? '';

        return trim(preg_replace("/\n\s*\n\s*\n+/", "\n\n", $text) ?? '');
    }
}
