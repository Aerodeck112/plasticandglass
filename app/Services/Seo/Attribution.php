<?php

namespace App\Services\Seo;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/**
 * Marketing source attribution (first touch + last touch) for lead intake.
 *
 * What is kept: utm_source / utm_medium / utm_campaign / utm_term / utm_content, the mere PRESENCE of a Google or
 * Meta click id (never the id itself), the referrer host (never the full referrer URL) and the landing page path.
 * Every value is validated and scrubbed – anything that looks like an e-mail address, phone number or long token is dropped.
 *
 * Storage: the server-side session (no extra device storage, no consent needed) via CaptureAttribution; the browser
 * script may additionally keep a first-party cookie `pg_attr`, only after the visitor accepted the "analiză" category.
 *
 * Usage in lead intake:  $attribution = Attribution::fromRequest($request);
 */
class Attribution
{
    public const SESSION_KEY = 'pg.attribution';

    public const COOKIE = 'pg_attr';

    public const UTM_KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];

    public const FIELDS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'has_gclid', 'has_fbclid', 'referrer_host', 'landing_page'];

    /**
     * Attribution for the current request. Hidden form fields (`attribution[...]`, also flat `utm_*`) win over the
     * consented cookie, which wins over the server session.
     *
     * @return array{utm_source: ?string, utm_medium: ?string, utm_campaign: ?string, utm_term: ?string, utm_content: ?string,
     *     has_gclid: bool, has_fbclid: bool, referrer_host: ?string, landing_page: ?string, first_touch: array<string, mixed>}
     */
    public static function fromRequest(Request $request): array
    {
        $session = self::fromSession($request);
        $cookie = self::fromCookie($request);
        $input = $request->input('attribution');
        $input = is_array($input) ? $input : [];

        foreach (self::UTM_KEYS as $key) {
            if (! isset($input[$key]) && is_scalar($request->input($key))) {
                $input[$key] = $request->input($key);
            }
        }

        $inputFirst = is_array($input['first_touch'] ?? null) ? $input['first_touch'] : [];
        // Flat first-touch fields: attribution[ft_utm_source] …
        foreach ($input as $key => $value) {
            if (is_string($key) && str_starts_with($key, 'ft_')) {
                $inputFirst[substr($key, 3)] = $value;
            }
        }

        $last = self::firstNonEmpty([self::sanitize($input), self::sanitize($cookie['last'] ?? []), self::sanitize($session['last'] ?? [])]);
        $first = self::firstNonEmpty([self::sanitize($inputFirst), self::sanitize($cookie['first'] ?? []), self::sanitize($session['first'] ?? [])]);

        if (self::isEmpty($first)) {
            $first = $last;
        }

        return array_merge($last, ['first_touch' => $first]);
    }

    /**
     * Touch described by the request itself (query string + Referer header), or null when it carries no signal
     * (direct visit / internal navigation).
     *
     * @return array<string, mixed>|null
     */
    public static function touchFromRequest(Request $request): ?array
    {
        $touch = self::sanitize([
            'utm_source' => $request->query('utm_source'),
            'utm_medium' => $request->query('utm_medium'),
            'utm_campaign' => $request->query('utm_campaign'),
            'utm_term' => $request->query('utm_term'),
            'utm_content' => $request->query('utm_content'),
            'has_gclid' => $request->query->has('gclid') || $request->query->has('gbraid') || $request->query->has('wbraid'),
            'has_fbclid' => $request->query->has('fbclid'),
            'referrer_host' => self::externalReferrerHost($request),
            'landing_page' => '/'.ltrim($request->path(), '/'),
        ]);

        $hasSignal = $touch['utm_source'] !== null || $touch['utm_medium'] !== null || $touch['utm_campaign'] !== null
            || $touch['has_gclid'] || $touch['has_fbclid'] || $touch['referrer_host'] !== null;

        return $hasSignal ? $touch : null;
    }

    /**
     * Store the touch of this request in the session: first touch once, last touch whenever a new signal arrives.
     */
    public static function capture(Request $request): void
    {
        if (! $request->hasSession()) {
            return;
        }

        try {
            $stored = (array) $request->session()->get(self::SESSION_KEY, []);
            $touch = self::touchFromRequest($request);

            if ($touch === null) {
                if ($stored !== []) {
                    return;
                }

                // Direct visit: remember only the landing page.
                $touch = self::sanitize(['landing_page' => '/'.ltrim($request->path(), '/')]);
            }

            $stored['first'] ??= $touch;

            if (! isset($stored['last']) || self::touchFromRequest($request) !== null) {
                $stored['last'] = $touch;
            }

            $request->session()->put(self::SESSION_KEY, $stored);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Validated, PII-free attribution record with every key present.
     *
     * @param  array<array-key, mixed>  $data
     * @return array{utm_source: ?string, utm_medium: ?string, utm_campaign: ?string, utm_term: ?string, utm_content: ?string,
     *     has_gclid: bool, has_fbclid: bool, referrer_host: ?string, landing_page: ?string}
     */
    public static function sanitize(array $data): array
    {
        $out = [];

        foreach (self::UTM_KEYS as $key) {
            $out[$key] = self::cleanValue($data[$key] ?? null);
        }

        $out['has_gclid'] = self::bool($data['has_gclid'] ?? $data['gclid_present'] ?? $data['gclid'] ?? false);
        $out['has_fbclid'] = self::bool($data['has_fbclid'] ?? $data['fbclid_present'] ?? $data['fbclid'] ?? false);
        $out['referrer_host'] = self::cleanHost($data['referrer_host'] ?? null);
        $out['landing_page'] = self::cleanPath($data['landing_page'] ?? null);

        return $out;
    }

    public static function cleanValue(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim(Str::limit(strip_tags((string) $value), 100, ''));

        if ($value === '' || ! preg_match('/^[\pL\pN _.\-+|:()\/]+$/u', $value)) {
            return null;
        }

        return self::looksLikePii($value) ? null : $value;
    }

    public static function cleanHost(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = Str::lower(trim((string) $value));
        $value = (string) (preg_match('#^[a-z][a-z0-9+.\-]*://#', $value) ? parse_url($value, PHP_URL_HOST) : $value);
        $value = preg_replace('/^www\./', '', $value) ?? '';

        return strlen($value) <= 100 && preg_match('/^(?:[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/', $value) ? $value : null;
    }

    public static function cleanPath(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $path = (string) parse_url(trim((string) $value), PHP_URL_PATH);
        $path = '/'.ltrim(Str::limit($path, 200, ''), '/');

        if (! preg_match('#^/[\pL\pN\-_./%]*$#u', $path) || self::looksLikePii(rawurldecode($path))) {
            return null;
        }

        // Token pages: keep the section, never the token.
        return preg_replace('#^/(portal|oferta|dezabonare)/.+$#', '/$1', $path);
    }

    public static function looksLikePii(string $value): bool
    {
        return (bool) preg_match('/@|(?:\+?\d[\s.\-()]*){9,}|\b[A-HJ-NPR-Z0-9]{17}\b|[A-Za-z0-9_\-]{33,}/', $value);
    }

    protected static function externalReferrerHost(Request $request): ?string
    {
        $host = self::cleanHost($request->headers->get('referer'));

        if ($host === null) {
            return null;
        }

        $own = array_filter([
            preg_replace('/^www\./', '', Str::lower($request->getHost())),
            preg_replace('/^www\./', '', SeoUrls::host()),
        ]);

        return in_array($host, $own, true) ? null : $host;
    }

    /**
     * @return array<string, mixed>
     */
    protected static function fromSession(Request $request): array
    {
        try {
            return $request->hasSession() ? (array) $request->session()->get(self::SESSION_KEY, []) : [];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * The consented browser cookie (JSON: {"first": {...}, "last": {...}}). Untrusted input – sanitised by the caller.
     *
     * @return array<string, mixed>
     */
    protected static function fromCookie(Request $request): array
    {
        $raw = $request->cookies->get(self::COOKIE);

        if (! is_string($raw) || $raw === '' || strlen($raw) > 2000) {
            return [];
        }

        $data = json_decode(rawurldecode($raw), true);

        return is_array($data)
            ? ['first' => is_array($data['first'] ?? null) ? $data['first'] : [], 'last' => is_array($data['last'] ?? null) ? $data['last'] : []]
            : [];
    }

    /**
     * @param  array<int, array<string, mixed>>  $candidates
     * @return array<string, mixed>
     */
    protected static function firstNonEmpty(array $candidates): array
    {
        foreach ($candidates as $candidate) {
            if (! self::isEmpty($candidate)) {
                return $candidate;
            }
        }

        return self::sanitize([]);
    }

    /**
     * @param  array<string, mixed>  $touch
     */
    protected static function isEmpty(array $touch): bool
    {
        return array_filter($touch) === [];
    }

    protected static function bool(mixed $value): bool
    {
        return is_bool($value) ? $value : in_array(Str::lower(trim((string) (is_scalar($value) ? $value : ''))), ['1', 'true', 'yes', 'on'], true);
    }
}
