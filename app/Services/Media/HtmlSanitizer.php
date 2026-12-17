<?php

namespace App\Services\Media;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Allow-list based HTML sanitiser for rich text coming from the admin editor (or from AI drafts / imports).
 *
 * - Only the tags in ALLOWED_TAGS survive. Dangerous containers (script, style, iframe, object, svg, form …) are
 *   removed together with their content; any other unknown tag is unwrapped (its text/children are kept).
 * - Only allow-listed attributes survive; every `on*` attribute is dropped; URLs may only be http(s), mailto, tel
 *   or relative – `javascript:`, `data:`, `vbscript:` and protocol-relative URLs are removed.
 * - `style` is reduced to a tiny set of harmless properties (text alignment).
 * - `<iframe>` embeds are OFF by default. When enabled, only https YouTube / Google Maps embed URLs are kept.
 */
class HtmlSanitizer
{
    /** Tags that are kept (everything else is unwrapped or dropped). */
    public const ALLOWED_TAGS = [
        'p', 'br', 'hr', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'strong', 'b', 'em', 'i', 'u', 's', 'del', 'ins', 'mark', 'small', 'sub', 'sup',
        'blockquote', 'cite', 'q', 'code', 'pre', 'kbd',
        'ul', 'ol', 'li', 'dl', 'dt', 'dd',
        'a', 'img', 'figure', 'figcaption', 'picture', 'source',
        'table', 'caption', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'colgroup', 'col',
        'div', 'span', 'details', 'summary', 'abbr', 'time',
    ];

    /** Tags removed together with everything inside them. */
    public const DROP_WITH_CONTENT = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'noscript', 'template',
        'svg', 'math', 'form', 'input', 'button', 'select', 'option', 'textarea', 'link', 'meta', 'base', 'head', 'title',
        'audio', 'video', 'canvas', 'dialog', 'slot', 'portal', 'xml', 'noembed', 'noframes', 'plaintext', 'xmp', 'listing',
    ];

    /** Attributes allowed on every tag. */
    public const GLOBAL_ATTRIBUTES = ['class', 'id', 'title', 'lang', 'dir', 'style'];

    /** tag => extra allowed attributes. */
    public const TAG_ATTRIBUTES = [
        'a' => ['href', 'target', 'rel', 'name'],
        'img' => ['src', 'srcset', 'sizes', 'alt', 'width', 'height', 'loading', 'decoding'],
        'source' => ['srcset', 'sizes', 'type', 'media'],
        'td' => ['colspan', 'rowspan', 'headers'],
        'th' => ['colspan', 'rowspan', 'headers', 'scope'],
        'col' => ['span'],
        'colgroup' => ['span'],
        'ol' => ['start', 'reversed', 'type'],
        'li' => ['value'],
        'time' => ['datetime'],
        'details' => ['open'],
        'blockquote' => ['cite'],
        'q' => ['cite'],
        'iframe' => ['src', 'width', 'height', 'allowfullscreen', 'loading', 'referrerpolicy', 'title'],
    ];

    /** Attributes whose value is a single URL. */
    public const URL_ATTRIBUTES = ['href', 'src', 'cite'];

    public const ALLOWED_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    /** CSS properties kept inside `style` (value must match the pattern). */
    public const ALLOWED_STYLES = [
        'text-align' => '/^(left|right|center|justify|start|end)$/i',
    ];

    /** Hosts (+ path prefix) accepted for iframes when embeds are enabled. */
    public const EMBED_SOURCES = [
        'www.youtube.com' => '/embed/',
        'youtube.com' => '/embed/',
        'www.youtube-nocookie.com' => '/embed/',
        'www.google.com' => '/maps/embed',
        'maps.google.com' => '/maps',
    ];

    public function __construct(protected bool $allowEmbeds = false) {}

    /**
     * New instance with YouTube / Google Maps iframes enabled or disabled.
     */
    public function withEmbeds(bool $allow = true): static
    {
        return new static($allow);
    }

    public function allowsEmbeds(): bool
    {
        return $this->allowEmbeds;
    }

    /**
     * Sanitise an HTML fragment. Null / blank input is returned as null.
     */
    public function sanitize(?string $html): ?string
    {
        if ($html === null) {
            return null;
        }

        // Strip NUL bytes and invalid UTF-8 sequences that could confuse the parser or the browser.
        $html = str_replace("\0", '', $html);
        $html = mb_convert_encoding($html, 'UTF-8', 'UTF-8');

        if (trim($html) === '') {
            return '';
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);

        // The <meta> forces UTF-8 decoding; the wrapper <div> gives us a stable root for the fragment.
        $document->loadHTML(
            '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body><div id="__sanitizer_root__">'
            .$html.'</div></body></html>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING,
        );

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->getElementById('__sanitizer_root__');

        if (! $root instanceof DOMElement) {
            // Parser could not build the wrapper (pathological input): fall back to plain text.
            return e(strip_tags($html));
        }

        $this->cleanChildren($root);

        $output = '';

        foreach ($root->childNodes as $child) {
            $output .= $document->saveHTML($child);
        }

        return trim($output);
    }

    /**
     * Plain text version (all markup removed), handy for excerpts / meta descriptions.
     */
    public function toPlainText(?string $html): string
    {
        $clean = (string) $this->sanitize($html);

        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
    }

    protected function cleanChildren(DOMNode $parent): void
    {
        // Snapshot: the live NodeList changes while we remove / unwrap nodes.
        foreach (iterator_to_array($parent->childNodes) as $node) {
            $this->cleanNode($node);
        }
    }

    protected function cleanNode(DOMNode $node): void
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            return;
        }

        // Comments, CDATA, processing instructions, doctypes … are never needed in content.
        if (! $node instanceof DOMElement) {
            $node->parentNode?->removeChild($node);

            return;
        }

        $tag = strtolower($node->localName ?? $node->nodeName);

        if ($tag === 'iframe' && $this->allowEmbeds && $this->isAllowedEmbed($node)) {
            $this->cleanAttributes($node, 'iframe');
            $node->setAttribute('loading', 'lazy');
            $node->setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');

            // An iframe has no meaningful children.
            while ($node->firstChild) {
                $node->removeChild($node->firstChild);
            }

            return;
        }

        if (in_array($tag, self::DROP_WITH_CONTENT, true) || str_contains($node->nodeName, ':')) {
            $node->parentNode?->removeChild($node);

            return;
        }

        if (! in_array($tag, self::ALLOWED_TAGS, true)) {
            // Unknown but harmless container: keep the (cleaned) children, drop the tag itself.
            $this->cleanChildren($node);
            $this->unwrap($node);

            return;
        }

        $this->cleanAttributes($node, $tag);
        $this->cleanChildren($node);
    }

    protected function unwrap(DOMElement $node): void
    {
        $parent = $node->parentNode;

        if (! $parent) {
            return;
        }

        while ($node->firstChild) {
            $parent->insertBefore($node->firstChild, $node);
        }

        $parent->removeChild($node);
    }

    protected function cleanAttributes(DOMElement $node, string $tag): void
    {
        $allowed = array_merge(self::GLOBAL_ATTRIBUTES, self::TAG_ATTRIBUTES[$tag] ?? []);

        foreach (iterator_to_array($node->attributes) as $attribute) {
            $name = strtolower($attribute->nodeName);
            $value = (string) $attribute->nodeValue;

            if (! in_array($name, $allowed, true) || str_starts_with($name, 'on')) {
                $node->removeAttributeNode($attribute);

                continue;
            }

            if (in_array($name, self::URL_ATTRIBUTES, true)) {
                $url = $this->safeUrl($value, $tag === 'img' || $tag === 'iframe' ? ['http', 'https'] : self::ALLOWED_SCHEMES);

                if ($url === null) {
                    $node->removeAttributeNode($attribute);
                } else {
                    $node->setAttribute($name, $url);
                }

                continue;
            }

            if ($name === 'srcset') {
                $srcset = $this->safeSrcset($value);
                $srcset === null ? $node->removeAttributeNode($attribute) : $node->setAttribute($name, $srcset);

                continue;
            }

            if ($name === 'style') {
                $style = $this->safeStyle($value);
                $style === '' ? $node->removeAttributeNode($attribute) : $node->setAttribute($name, $style);

                continue;
            }

            if ($name === 'target' && ! in_array(strtolower($value), ['_blank', '_self'], true)) {
                $node->removeAttributeNode($attribute);

                continue;
            }

            if ($name === 'id' && ! preg_match('/^[A-Za-z][\w\-:.]*$/', $value)) {
                $node->removeAttributeNode($attribute);
            }
        }

        // Links opened in a new tab must not give the target page access to window.opener.
        if ($tag === 'a' && strtolower($node->getAttribute('target')) === '_blank') {
            $rel = array_filter(explode(' ', strtolower($node->getAttribute('rel'))));
            $node->setAttribute('rel', implode(' ', array_unique(array_merge($rel, ['noopener', 'noreferrer']))));
        }
    }

    /**
     * Returns the URL when it is relative or uses an allowed scheme, otherwise null.
     *
     * @param  array<int, string>  $schemes
     */
    public function safeUrl(string $url, array $schemes = self::ALLOWED_SCHEMES): ?string
    {
        $url = trim($url);

        if ($url === '') {
            return null;
        }

        // Browsers ignore ASCII control characters and whitespace inside the scheme ("java\tscript:").
        $probe = preg_replace('/[\x00-\x20\x7F]+/', '', html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '';
        $probe = str_replace(["\u{200B}", "\u{200C}", "\u{200D}", "\u{FEFF}", "\u{00A0}"], '', $probe);

        if ($probe === '' || str_starts_with($probe, '//') || str_starts_with($probe, '\\')) {
            return null;
        }

        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $probe, $match)) {
            return in_array(strtolower($match[1]), $schemes, true) ? $url : null;
        }

        // No scheme: relative URL, anchor or query string. A colon before the first "/", "?" or "#" would be a scheme.
        $head = strtok($probe, '/?#');

        if ($head !== false && str_contains($head, ':')) {
            return null;
        }

        return $url;
    }

    protected function safeSrcset(string $value): ?string
    {
        $candidates = [];

        foreach (explode(',', $value) as $candidate) {
            $parts = preg_split('/\s+/', trim($candidate), 2) ?: [];
            $url = $this->safeUrl($parts[0] ?? '', ['http', 'https']);

            if ($url === null) {
                continue;
            }

            $descriptor = isset($parts[1]) && preg_match('/^\d+(\.\d+)?[wx]$/', trim($parts[1])) ? ' '.trim($parts[1]) : '';
            $candidates[] = $url.$descriptor;
        }

        return $candidates === [] ? null : implode(', ', $candidates);
    }

    protected function safeStyle(string $value): string
    {
        $kept = [];

        foreach (explode(';', $value) as $declaration) {
            if (! str_contains($declaration, ':')) {
                continue;
            }

            [$property, $propertyValue] = array_map('trim', explode(':', $declaration, 2));
            $property = strtolower($property);

            if (isset(self::ALLOWED_STYLES[$property]) && preg_match(self::ALLOWED_STYLES[$property], $propertyValue)) {
                $kept[] = $property.': '.strtolower($propertyValue);
            }
        }

        return implode('; ', $kept);
    }

    protected function isAllowedEmbed(DOMElement $iframe): bool
    {
        $src = trim($iframe->getAttribute('src'));
        $parts = parse_url($src);

        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return false;
        }

        $host = strtolower($parts['host'] ?? '');
        $prefix = self::EMBED_SOURCES[$host] ?? null;

        return $prefix !== null && str_starts_with($parts['path'] ?? '', $prefix);
    }
}
