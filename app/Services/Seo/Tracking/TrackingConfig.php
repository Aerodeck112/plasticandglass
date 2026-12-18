<?php

namespace App\Services\Seo\Tracking;

use App\Models\Page;
use App\Services\Seo\Attribution;
use App\Services\Seo\SeoUrls;
use Throwable;

/**
 * Configuration handed to the browser scripts (consent.js, tracking.js) through the JSON data island
 * <script type="application/json" id="pg-config">. Contains public identifiers only – never a secret.
 */
class TrackingConfig
{
    public const CONSENT_COOKIE = 'pg_consent';

    public const CONSENT_MAX_AGE_DAYS = 182;

    public const ATTRIBUTION_MAX_AGE_DAYS = 90;

    /** Third-party script hosts the tag loader may request (must be on the CSP allow-list). */
    public const SCRIPT_HOSTS = [
        'ga4' => 'https://www.googletagmanager.com',
        'gtm' => 'https://www.googletagmanager.com',
        'ads' => 'https://www.googletagmanager.com',
        'meta' => 'https://connect.facebook.net',
    ];

    public function policyVersion(): string
    {
        return (string) (settings('gdpr.cookie_policy_version') ?: settings('gdpr.policy_version') ?: '1.0');
    }

    public function bannerEnabled(): bool
    {
        return (bool) settings('gdpr.cookie_banner_enabled', true);
    }

    /**
     * Whether the raw `pg_consent` cookie value (written by consent.js or by the no-JS form fallback) holds a decision
     * for the current policy version that has not expired. Mirrors parseConsent()/isConsentValid() in consent.js, so
     * the server renders the banner markup only for visitors who still have to answer.
     */
    public function hasValidConsent(mixed $cookie): bool
    {
        if (! is_string($cookie) || $cookie === '' || strlen($cookie) > 400) {
            return false;
        }

        $data = json_decode(rawurldecode($cookie), true);

        if (! is_array($data) || ! is_string($data['v'] ?? null) || ! is_numeric($data['t'] ?? null) || ! is_array($data['c'] ?? null)) {
            return false;
        }

        $age = time() - (int) $data['t'];

        return hash_equals($this->policyVersion(), $data['v']) && $age >= 0 && $age <= self::CONSENT_MAX_AGE_DAYS * 86400;
    }

    /**
     * Cookie value for a decision, in the format consent.js reads (the cookie layer URL-encodes it).
     *
     * @param  array<string, bool>  $choices
     */
    public function consentCookieValue(array $choices): string
    {
        return (string) json_encode([
            'v' => $this->policyVersion(),
            't' => time(),
            'c' => [
                'p' => empty($choices['preferences']) ? 0 : 1,
                'a' => empty($choices['analytics']) ? 0 : 1,
                'm' => empty($choices['marketing']) ? 0 : 1,
            ],
        ]);
    }

    public function ga4Id(): ?string
    {
        return $this->id(settings('analytics.ga4_measurement_id'), '/^G-[A-Z0-9]{4,20}$/');
    }

    public function gtmId(): ?string
    {
        return $this->id(settings('analytics.gtm_id'), '/^GTM-[A-Z0-9]{4,12}$/');
    }

    public function adsId(): ?string
    {
        return $this->id(settings('analytics.google_ads_id'), '/^AW-\d{6,15}$/');
    }

    public function metaPixelId(): ?string
    {
        return $this->id(settings('analytics.meta_pixel_id'), '/^\d{5,20}$/');
    }

    /**
     * Google Ads conversion labels per event name: {"generate_lead": "AbCdEfGh"}.
     *
     * @return array<string, string>
     */
    public function adsConversionLabels(): array
    {
        $labels = [];

        foreach ((array) settings('analytics.google_ads_conversion_labels', []) as $event => $label) {
            if (EventPolicy::allowsEvent($event) && is_string($label) && preg_match('/^[A-Za-z0-9_\-]{4,40}$/', $label)) {
                $labels[$event] = $label;
            }
        }

        return $labels;
    }

    public function hasThirdPartyIntegrations(): bool
    {
        return $this->ga4Id() !== null || $this->gtmId() !== null || $this->adsId() !== null || $this->metaPixelId() !== null;
    }

    /**
     * Published legal pages the banner may link to (a link is shown only when its page is public).
     *
     * @return array{cookies: ?string, privacy: ?string}
     */
    public function policyLinks(): array
    {
        $links = ['cookies' => null, 'privacy' => null];

        try {
            $slugs = Page::query()->published()->whereIn('slug', ['politica-cookies', 'politica-de-confidentialitate'])->pluck('slug')->all();
            $links['cookies'] = in_array('politica-cookies', $slugs, true) ? '/politica-cookies' : null;
            $links['privacy'] = in_array('politica-de-confidentialitate', $slugs, true) ? '/politica-de-confidentialitate' : null;
        } catch (Throwable) {
            // table missing during install
        }

        return $links;
    }

    /**
     * @return array<string, mixed>
     */
    public function forBrowser(): array
    {
        return [
            'policyVersion' => $this->policyVersion(),
            'csrf' => rescue(fn () => csrf_token(), null, false),
            'consent' => [
                'enabled' => $this->bannerEnabled(),
                'cookie' => self::CONSENT_COOKIE,
                'maxAgeDays' => self::CONSENT_MAX_AGE_DAYS,
                'endpoint' => '/pg/consent',
            ],
            'events' => [
                'endpoint' => settings('analytics.internal_enabled', true) ? '/pg/event' : null,
                'allowed' => EventPolicy::EVENTS,
                'params' => EventPolicy::PARAM_KEYS,
            ],
            'attribution' => [
                'cookie' => Attribution::COOKIE,
                'maxAgeDays' => self::ATTRIBUTION_MAX_AGE_DAYS,
                'ownHost' => preg_replace('/^www\./', '', SeoUrls::host()),
            ],
            'integrations' => [
                'ga4' => $this->ga4Id(),
                'gtm' => $this->gtmId(),
                'ads' => $this->adsId(),
                'adsLabels' => (object) $this->adsConversionLabels(),
                'metaPixel' => $this->metaPixelId(),
            ],
            // Explicit admin opt-in: load Google tags before consent in "denied" state (cookieless pings). Default off.
            'advancedConsentMode' => (bool) settings('analytics.advanced_consent_mode', false),
        ];
    }

    protected function id(mixed $value, string $pattern): ?string
    {
        $value = strtoupper(trim((string) $value));

        return $value !== '' && preg_match($pattern, $value) ? $value : null;
    }
}
