<?php

namespace App\Services\Seo\Tracking;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Meta Conversions API (server-side events), used by lead intake AFTER a successful submission:
 *
 *   app(MetaConversionsApi::class)->send('Lead', $eventId, marketingConsent: $consented,
 *       user: ['email' => $email, 'phone' => $phone], sourceUrl: $pageUrl, custom: ['form_key' => 'quote']);
 *
 * Safeguards:
 *  - disabled unless a Pixel id, the admin switch `analytics.meta_capi_enabled` and the encrypted access token
 *    `analytics.meta_capi_token` are all set;
 *  - nothing is sent without the visitor's marketing consent;
 *  - identifiers leave the server only as SHA-256 hashes (normalised e-mail / E.164 phone); no names, no IP address;
 *  - `event_id` must equal the browser pixel's eventID so Meta de-duplicates the two;
 *  - custom data goes through the same allow-list / scrubber as browser events;
 *  - never throws, short timeout (a slow Meta endpoint must not slow down a form submission – call it from a queued job).
 */
class MetaConversionsApi
{
    public const API_VERSION = 'v21.0';

    public const EVENTS = ['Lead', 'Contact', 'Schedule', 'SubmitApplication', 'CompleteRegistration'];

    public function __construct(protected TrackingConfig $config) {}

    public function isConfigured(): bool
    {
        return $this->config->metaPixelId() !== null
            && (bool) settings('analytics.meta_capi_enabled', false)
            && filled($this->token());
    }

    /**
     * @param  array{email?: ?string, phone?: ?string, fbp?: ?string, fbc?: ?string, user_agent?: ?string}  $user
     * @param  array<string, mixed>  $custom
     */
    public function send(string $eventName, string $eventId, bool $marketingConsent, array $user = [], ?string $sourceUrl = null, array $custom = []): bool
    {
        if (! $marketingConsent || ! $this->isConfigured() || ! in_array($eventName, self::EVENTS, true) || trim($eventId) === '') {
            return false;
        }

        $userData = array_filter([
            'em' => ($email = $this->hashEmail($user['email'] ?? null)) ? [$email] : null,
            'ph' => ($phone = $this->hashPhone($user['phone'] ?? null)) ? [$phone] : null,
            'fbp' => $this->cookieValue($user['fbp'] ?? null),
            'fbc' => $this->cookieValue($user['fbc'] ?? null),
            'client_user_agent' => filled($user['user_agent'] ?? null) ? mb_substr((string) $user['user_agent'], 0, 500) : null,
        ]);

        if (! isset($userData['em']) && ! isset($userData['ph'])) {
            return false;
        }

        $event = array_filter([
            'event_name' => $eventName,
            'event_time' => now()->timestamp,
            'event_id' => mb_substr($eventId, 0, 64),
            'action_source' => 'website',
            'event_source_url' => $this->sourceUrl($sourceUrl),
            'user_data' => $userData,
            'custom_data' => EventPolicy::scrub($custom) ?: null,
        ]);

        $payload = ['data' => [$event]];

        if (filled($testCode = settings('analytics.meta_capi_test_code'))) {
            $payload['test_event_code'] = (string) $testCode;
        }

        try {
            $response = Http::timeout(5)->connectTimeout(3)->asJson()->acceptJson()
                ->withToken((string) $this->token())
                ->post('https://graph.facebook.com/'.self::API_VERSION.'/'.$this->config->metaPixelId().'/events', $payload);

            if (! $response->successful()) {
                Log::warning('Meta Conversions API rejected the event.', ['status' => $response->status(), 'event' => $eventName]);

                return false;
            }

            return true;
        } catch (Throwable $exception) {
            Log::warning('Meta Conversions API request failed.', ['event' => $eventName, 'error' => $exception->getMessage()]);

            return false;
        }
    }

    public function hashEmail(mixed $email): ?string
    {
        $email = mb_strtolower(trim((string) (is_scalar($email) ? $email : '')));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? hash('sha256', $email) : null;
    }

    /**
     * Digits only, with country code (Romanian national numbers "07…" become "407…").
     */
    public function hashPhone(mixed $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) (is_scalar($phone) ? $phone : '')) ?? '';
        $digits = preg_replace('/^00/', '', $digits) ?? '';

        if (preg_match('/^0\d{9}$/', $digits)) {
            $digits = '4'.$digits;
        }

        return strlen($digits) >= 10 && strlen($digits) <= 15 ? hash('sha256', $digits) : null;
    }

    protected function token(): ?string
    {
        $token = settings('analytics.meta_capi_token');

        return is_string($token) && trim($token) !== '' ? trim($token) : null;
    }

    protected function cookieValue(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^fb\.[0-9]\.[0-9]+\.[A-Za-z0-9_\-.]{1,200}$/', $value) ? $value : null;
    }

    /**
     * Origin + path only (no query string: it may carry personal data or tokens).
     */
    protected function sourceUrl(?string $url): ?string
    {
        if (blank($url)) {
            return null;
        }

        $parts = parse_url((string) $url);

        if (! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $path = preg_replace('#^/(portal|oferta)/.+$#', '/$1', $parts['path'] ?? '/');

        return $parts['scheme'].'://'.$parts['host'].$path;
    }
}
