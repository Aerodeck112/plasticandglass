<?php

namespace App\Services\Forms;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * First-touch attribution kept in the visitor's session (no cookie of its own, no personal data):
 * utm_* parameters, external referrer and landing page. Delegates to App\Services\Seo\Attribution when the SEO
 * module provides it.
 */
class AttributionCapture
{
    public const SESSION_KEY = 'forms.attribution';

    public const UTM = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];

    /** Remember the first touch; later page views never overwrite it. */
    public function remember(Request $request): void
    {
        if (! $request->hasSession() || $request->session()->has(self::SESSION_KEY)) {
            return;
        }

        $request->session()->put(self::SESSION_KEY, $this->fromRequest($request));
    }

    /**
     * @return array{utm: array<string, string>, referrer: ?string, landing_page: ?string}
     */
    public function resolve(Request $request): array
    {
        $external = 'App\\Services\\Seo\\Attribution';

        if (class_exists($external) && method_exists($external, 'fromRequest')) {
            try {
                $value = $external::fromRequest($request);
                $value = is_array($value) ? $value : (method_exists($value, 'toArray') ? $value->toArray() : (array) $value);
                $utm = [];

                foreach (self::UTM as $key) {
                    $candidate = $value[$key] ?? ($value['utm'][$key] ?? ($value['utm'][substr($key, 4)] ?? null));

                    if ($clean = self::clean($candidate, 150)) {
                        $utm[$key] = $clean;
                    }
                }

                $referrer = $value['referrer'] ?? ($value['referrer_host'] ?? null);

                if ($utm !== [] || filled($referrer) || filled($value['landing_page'] ?? null)) {
                    return ['utm' => $utm, 'referrer' => self::clean($referrer, 500), 'landing_page' => self::clean($value['landing_page'] ?? null, 500)];
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $stored = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;

        return is_array($stored) && isset($stored['utm']) ? $stored : $this->fromRequest($request);
    }

    /**
     * @return array{utm: array<string, string>, referrer: ?string, landing_page: ?string}
     */
    protected function fromRequest(Request $request): array
    {
        $utm = [];

        foreach (self::UTM as $key) {
            if ($clean = self::clean($request->query($key), 150)) {
                $utm[$key] = $clean;
            }
        }

        $referrer = self::clean($request->headers->get('referer'), 500);

        if ($referrer && parse_url($referrer, PHP_URL_HOST) === $request->getHost()) {
            $referrer = null; // internal navigation is not a traffic source
        }

        return ['utm' => $utm, 'referrer' => $referrer ? Str::before($referrer, '?') : null, 'landing_page' => '/'.ltrim($request->path(), '/')];
    }

    protected static function clean(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim((string) preg_replace('/[\x00-\x1F\x7F<>"\']/u', '', $value));

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
