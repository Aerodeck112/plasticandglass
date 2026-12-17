<?php

namespace App\Services\EmailMarketing;

/**
 * Click-tracking links. A tracked link is bound to one send (tracking token) and carries the target URL plus an
 * HMAC over (token, url) keyed with APP_KEY. The redirect endpoint additionally requires the target to be one of
 * the links of that campaign, so the endpoint can never be abused as an open redirect.
 */
class LinkTracker
{
    public function signature(string $trackingToken, string $url): string
    {
        return substr(hash_hmac('sha256', $trackingToken.'|'.$url, (string) config('app.key')), 0, 40);
    }

    public function isValid(string $trackingToken, string $url, ?string $signature): bool
    {
        return is_string($signature) && hash_equals($this->signature($trackingToken, $url), $signature);
    }

    public function trackedUrl(string $trackingToken, string $url): string
    {
        return route('growth.track.click', ['token' => $trackingToken, 'u' => self::encode($url), 's' => $this->signature($trackingToken, $url)]);
    }

    /**
     * Rewrite absolute http(s) links of an HTML body, except the excluded ones (unsubscribe link).
     *
     * @param  array<int, string>  $exclude
     */
    public function rewrite(string $html, string $trackingToken, array $exclude = []): string
    {
        return (string) preg_replace_callback('/(<a\b[^>]*?\bhref\s*=\s*)(["\'])(https?:\/\/[^"\']+)\2/i', function (array $m) use ($trackingToken, $exclude): string {
            $url = html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');

            if (in_array($url, $exclude, true)) {
                return $m[0];
            }

            return $m[1].$m[2].e($this->trackedUrl($trackingToken, $url)).$m[2];
        }, $html);
    }

    /**
     * Absolute http(s) link targets present in an HTML body.
     *
     * @return array<int, string>
     */
    public function links(string $html): array
    {
        preg_match_all('/<a\b[^>]*?\bhref\s*=\s*(["\'])(https?:\/\/[^"\']+)\1/i', $html, $matches);

        return array_values(array_unique(array_map(
            fn (string $url) => html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            $matches[2] ?? [],
        )));
    }

    public static function encode(string $url): string
    {
        return rtrim(strtr(base64_encode($url), '+/', '-_'), '=');
    }

    public static function decode(?string $value): ?string
    {
        if (! is_string($value) || $value === '' || strlen($value) > 4000) {
            return null;
        }

        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}
