<?php

namespace App\Services\Analytics;

use App\Models\AnalyticsEvent;
use App\Support\Tokens;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/**
 * First-party, server-side, cookieless analytics (table `analytics_events`). No external service is contacted.
 *
 *   app(EventRecorder::class)->record('form_submit', ['form' => 'contact', 'step' => 2]);
 *
 * Privacy by construction:
 *  - the visitor is only a keyed HMAC of (IP + user agent + day) – not reversible, rotates daily, no cookie;
 *  - meta keys that look personal (name, email, phone, plate, vin, address, message …) are dropped;
 *  - meta values that look like an e-mail address, a phone number, a Romanian plate or a VIN are dropped;
 *  - query strings are removed from paths, except utm_* which go to source / medium / campaign.
 *
 * Recording never throws: analytics must not break a page.
 */
class EventRecorder
{
    /** Well-known event names (others are allowed; names are normalised to snake_case, max 64 chars). */
    public const PAGE_VIEW = 'page_view';

    public const FORM_START = 'form_start';

    public const FORM_SUBMIT = 'form_submit';

    public const CTA_CLICK = 'cta_click';

    /** Meta keys (fragments) that are never stored. */
    public const BLOCKED_KEY_FRAGMENTS = [
        'name', 'nume', 'prenume', 'email', 'e-mail', 'mail', 'phone', 'telefon', 'tel', 'mobil', 'whatsapp',
        'plate', 'numar', 'număr', 'inmatriculare', 'vin', 'serie', 'sasiu', 'șasiu', 'address', 'adresa', 'adresă',
        'cnp', 'cui', 'iban', 'message', 'mesaj', 'details', 'detalii', 'description', 'descriere', 'comment',
        'password', 'token', 'secret', 'ip', 'user_agent', 'ua', 'query', 'q', 'search',
    ];

    /** Keys that contain a blocked fragment but are known to be harmless. */
    public const ALLOWED_KEYS = ['form_name', 'event_name', 'step_name', 'service_name', 'button_name', 'page_name', 'field_name', 'tab_name'];

    public const MAX_META_ITEMS = 20;

    public function __construct(protected ?Request $request = null) {}

    /**
     * @param  array<string, mixed>  $meta
     */
    public function record(string $name, array $meta = []): ?AnalyticsEvent
    {
        try {
            if (! settings('analytics.internal_enabled', true)) {
                return null;
            }

            $request = $this->request ?? (app()->bound('request') ? request() : null);

            if ($request && $this->isBot($request)) {
                return null;
            }

            $name = Str::limit(Str::snake(preg_replace('/[^A-Za-z0-9_ .-]+/', '', $name) ?? ''), 64, '');

            if ($name === '') {
                return null;
            }

            $path = $this->cleanPath($meta['path'] ?? null) ?? ($request ? $this->cleanPath($request->path()) : null);
            unset($meta['path']);

            $utm = [];

            foreach (['source', 'medium', 'campaign'] as $part) {
                $value = $meta['utm_'.$part] ?? $meta[$part] ?? $request?->query('utm_'.$part);
                unset($meta['utm_'.$part], $meta[$part]);
                $utm[$part] = $this->cleanScalar($value, 255);
            }

            $clean = $this->sanitizeMeta($meta);

            return AnalyticsEvent::query()->create([
                'name' => $name,
                'session_hash' => $this->sessionHash($request),
                'path' => $path,
                'source' => $utm['source'],
                'medium' => $utm['medium'],
                'campaign' => $utm['campaign'],
                'meta' => $clean === [] ? null : $clean,
            ]);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Remove anything that looks personal from an event's meta array (recursively flattened one level).
     *
     * @param  array<string|int, mixed>  $meta
     * @return array<string, scalar|null>
     */
    public function sanitizeMeta(array $meta): array
    {
        $clean = [];

        foreach ($meta as $key => $value) {
            if (count($clean) >= self::MAX_META_ITEMS) {
                break;
            }

            $key = Str::limit(Str::snake(preg_replace('/[^A-Za-z0-9_ăâîșțĂÂÎȘȚ-]+/u', '_', (string) $key) ?? ''), 48, '');

            if ($key === '' || $this->isBlockedKey($key)) {
                continue;
            }

            if (is_bool($value) || is_int($value) || is_float($value) || $value === null) {
                $clean[$key] = $value;

                continue;
            }

            if (! is_string($value)) {
                // Arrays / objects are not stored: they are the usual way PII sneaks in.
                continue;
            }

            $value = trim($value);

            if ($value === '' || $this->looksPersonal($value)) {
                continue;
            }

            $clean[$key] = Str::limit($value, 120, '');
        }

        return $clean;
    }

    public function isBlockedKey(string $key): bool
    {
        $key = mb_strtolower($key);

        if (in_array($key, self::ALLOWED_KEYS, true)) {
            return false;
        }

        $tokens = preg_split('/[_\-\s.]+/', $key) ?: [];

        foreach (self::BLOCKED_KEY_FRAGMENTS as $fragment) {
            if (in_array($fragment, $tokens, true) || (mb_strlen($fragment) >= 5 && str_contains($key, $fragment))) {
                return true;
            }
        }

        return false;
    }

    public function looksPersonal(string $value): bool
    {
        // e-mail address anywhere in the value
        if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $value)) {
            return true;
        }

        // phone number: 9+ digits once separators are removed
        if (preg_match('/(?:\+|00)?\d[\d\s().\-\/]{7,}\d/', $value, $m) && strlen(preg_replace('/\D+/', '', $m[0]) ?? '') >= 9) {
            return true;
        }

        // Romanian registration plate (B 123 ABC, CJ-12-XYZ, B123ABC) anywhere in the value
        if (preg_match('/(?<![A-Z0-9])(?:B|[A-Z]{2})[\s\-]?\d{2,3}[\s\-]?[A-Z]{3}(?![A-Z0-9])/i', $value)) {
            return true;
        }

        // VIN: 17 characters, no I/O/Q
        if (preg_match('/(?<![A-Z0-9])(?=[A-HJ-NPR-Z0-9]*\d)[A-HJ-NPR-Z0-9]{17}(?![A-Z0-9])/i', $value)) {
            return true;
        }

        // CNP (13 digits)
        return (bool) preg_match('/(?<!\d)[1-9]\d{12}(?!\d)/', $value);
    }

    /**
     * Daily-rotating anonymous visitor hash (no cookie, not reversible).
     */
    public function sessionHash(?Request $request): ?string
    {
        if (! $request || blank($request->ip())) {
            return null;
        }

        return Tokens::fingerprint($request->ip().'|'.$request->userAgent().'|'.now()->format('Y-m-d'));
    }

    protected function cleanPath(mixed $path): ?string
    {
        if (! is_string($path) || trim($path) === '') {
            return null;
        }

        $path = (string) (parse_url(trim($path), PHP_URL_PATH) ?: '/');
        $path = '/'.ltrim($path, '/');

        // Never keep token-like or personal path segments (portal links, public quote links …).
        $segments = array_map(function (string $segment): string {
            $decoded = rawurldecode($segment);

            return (strlen($segment) >= 24 && preg_match('/^[A-Za-z0-9_\-]+$/', $segment)) || $this->looksPersonal($decoded) ? '…' : $segment;
        }, explode('/', $path));

        return Str::limit(implode('/', $segments), 500, '');
    }

    protected function cleanScalar(mixed $value, int $max): ?string
    {
        if (! is_string($value) || trim($value) === '' || $this->looksPersonal($value)) {
            return null;
        }

        return Str::limit(trim($value), $max, '');
    }

    protected function isBot(Request $request): bool
    {
        $agent = mb_strtolower((string) $request->userAgent());

        if ($agent === '') {
            return false;
        }

        foreach (['bot', 'crawl', 'spider', 'slurp', 'facebookexternalhit', 'preview', 'monitor', 'pingdom', 'curl/', 'wget/', 'python-requests', 'headless'] as $needle) {
            if (str_contains($agent, $needle)) {
                return true;
            }
        }

        return false;
    }
}
