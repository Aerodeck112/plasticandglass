<?php

namespace Tests\Feature\Seo;

use App\Enums\ConsentType;
use App\Models\AnalyticsEvent;
use App\Models\ConsentLog;
use App\Services\Seo\Attribution;
use App\Services\Seo\Tracking\MetaConversionsApi;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class ConsentAndTrackingTest extends SeoTestCase
{
    private function choices(bool $analytics, bool $marketing, bool $preferences = false): array
    {
        return ['preferences' => $preferences, 'analytics' => $analytics, 'marketing' => $marketing];
    }

    public function test_consent_choice_is_logged_per_category_with_policy_version_and_no_raw_ip(): void
    {
        app(Settings::class)->set('gdpr.cookie_policy_version', '2.1');

        $this->postJson('/pg/consent', ['version' => '2.1', 'action' => 'custom', 'choices' => $this->choices(true, false)])
            ->assertCreated()
            ->assertJson(['status' => 'recorded', 'policyVersion' => '2.1']);

        $logs = ConsentLog::query()->get();
        $this->assertCount(3, $logs);
        $this->assertTrue($logs->every(fn (ConsentLog $log): bool => $log->policy_version === '2.1'));
        $this->assertTrue($logs->every(fn (ConsentLog $log): bool => str_starts_with((string) $log->source, 'cookie-banner')));
        $this->assertTrue($logs->every(fn (ConsentLog $log): bool => $log->ip_hash !== '127.0.0.1' && ! str_contains((string) $log->ip_hash, '.')));

        $byType = $logs->mapWithKeys(fn (ConsentLog $log): array => [$log->type->value => (bool) $log->granted]);
        $this->assertSame(3, $byType->count());
        $this->assertSame(1, $byType->filter()->count(), 'only the analytics category was granted');
    }

    public function test_outdated_policy_version_is_refused_so_the_banner_asks_again(): void
    {
        app(Settings::class)->set('gdpr.cookie_policy_version', '2.0');

        $this->postJson('/pg/consent', ['version' => '1.0', 'action' => 'accept_all', 'choices' => $this->choices(true, true, true)])
            ->assertStatus(409)
            ->assertJson(['status' => 'outdated', 'policyVersion' => '2.0']);

        $this->assertSame(0, ConsentLog::query()->count());
    }

    public function test_consent_payload_is_validated(): void
    {
        $this->postJson('/pg/consent', ['version' => '1.0', 'action' => 'whatever', 'choices' => $this->choices(true, true)])->assertStatus(422);
        $this->postJson('/pg/consent', ['version' => '1.0', 'action' => 'custom', 'choices' => ['analytics' => true]])->assertStatus(422);
        $this->postJson('/pg/consent', ['version' => '1.0', 'action' => 'custom', 'choices' => $this->choices(true, true) + ['email' => 'a@b.ro']])->assertStatus(422);
        $this->assertSame(0, ConsentLog::query()->count());
    }

    public function test_consent_endpoint_is_throttled(): void
    {
        $payload = ['version' => '1.0', 'action' => 'reject_all', 'choices' => $this->choices(false, false)];
        $last = null;

        for ($i = 0; $i < 14; $i++) {
            $last = $this->postJson('/pg/consent', $payload);
        }

        $last->assertStatus(429);
    }

    public function test_banner_offers_equal_choices_and_no_third_party_script_is_in_the_html(): void
    {
        $this->seedContent();
        $settings = app(Settings::class);
        $settings->set('analytics.ga4_measurement_id', 'G-TEST12345');
        $settings->set('analytics.gtm_id', 'GTM-TEST123');
        $settings->set('analytics.meta_pixel_id', '1234567890123');

        $html = (string) $this->get('/')->assertOk()->getContent();

        foreach (['Acceptă toate', 'Respinge toate', 'Personalizează'] as $label) {
            $this->assertStringContainsString($label, $html);
        }

        // The three first-layer buttons share one class: no visually dominant "accept".
        $this->assertGreaterThanOrEqual(3, preg_match_all('/<button[^>]*class="pg-consent__btn"[^>]*data-consent-action="(accept_all|reject_all|customize)"/', $html));
        $this->assertStringContainsString('role="dialog"', $html);

        // Tags are injected by tracking.js only after consent – the server never prints them.
        foreach (['googletagmanager.com', 'google-analytics.com', 'connect.facebook.net', 'fbq(', 'gtag('] as $needle) {
            $this->assertStringNotContainsString($needle, $html, $needle);
        }

        // The ids travel in a JSON island (CSP: no inline executable script).
        $this->assertSame(1, preg_match('#<script type="application/json" id="pg-config"[^>]*>(.*?)</script>#s', $html, $m));
        $config = json_decode($m[1], true, 32, JSON_THROW_ON_ERROR);
        $this->assertSame('G-TEST12345', $config['integrations']['ga4']);
        $this->assertFalse($config['advancedConsentMode']);
        $this->assertSame('/pg/consent', $config['consent']['endpoint']);
        $this->assertSame(0, preg_match('#<script(?![^>]*(type="application/(ld\+)?json"|src=))[^>]*>#', $html), 'no inline executable script');
    }

    public function test_banner_is_server_rendered_visible_only_until_a_valid_decision_cookie_exists(): void
    {
        $this->seedContent();
        app(Settings::class)->set('gdpr.cookie_policy_version', '3.0');
        $config = app(\App\Services\Seo\Tracking\TrackingConfig::class);

        // No cookie: banner and its container are visible in the HTML (no JS needed), with a POST fallback form.
        $html = (string) $this->get('/')->assertOk()->getContent();
        $this->assertSame(1, preg_match('#<section class="pg-consent__banner"[^>]*>#', $html, $m));
        $this->assertStringNotContainsString('hidden', $m[0]);
        $this->assertSame(1, preg_match('#<form class="pg-consent__actions" method="post" action="[^"]*/pg/consent"#', $html));
        $this->assertStringContainsString('name="action" value="reject_all"', $html);
        $this->assertStringContainsString('name="action" value="accept_all"', $html);
        // The stylesheet is printed before the banner markup, so the banner never paints unstyled.
        if (preg_match('#<link[^>]+consent[^>]*\.css#', $html, $link, PREG_OFFSET_CAPTURE)) {
            $this->assertLessThan(strpos($html, 'id="pg-consent"'), $link[0][1]);
        }

        // Valid decision for the current policy version: banner stays hidden (the dialog markup is kept for "Setări cookie").
        $valid = rawurlencode($config->consentCookieValue(['analytics' => true]));
        $html = (string) $this->withUnencryptedCookie('pg_consent', $valid)->get('/')->assertOk()->getContent();
        $this->assertSame(1, preg_match('#<section class="pg-consent__banner"[^>]*>#', $html, $m));
        $this->assertStringContainsString('hidden', $m[0]);
        $this->assertStringContainsString('role="dialog"', $html);

        // Decision for an older policy version, an expired one or garbage: ask again.
        $old = rawurlencode((string) json_encode(['v' => '2.0', 't' => time(), 'c' => ['p' => 0, 'a' => 1, 'm' => 0]]));
        $expired = rawurlencode((string) json_encode(['v' => '3.0', 't' => time() - 200 * 86400, 'c' => ['p' => 0, 'a' => 1, 'm' => 0]]));
        foreach ([$old, $expired, 'garbage', '%7B%22v%22%3A1%7D'] as $cookie) {
            $html = (string) $this->withUnencryptedCookie('pg_consent', $cookie)->get('/')->assertOk()->getContent();
            preg_match('#<section class="pg-consent__banner"[^>]*>#', $html, $m);
            $this->assertStringNotContainsString('hidden', $m[0], $cookie);
        }
    }

    public function test_banner_buttons_work_without_javascript_via_form_post(): void
    {
        app(Settings::class)->set('gdpr.cookie_policy_version', '3.0');
        $config = app(\App\Services\Seo\Tracking\TrackingConfig::class);

        $response = $this->from(url('/servicii?x=1'))->post('/pg/consent', ['version' => '3.0', 'action' => 'reject_all']);
        $response->assertRedirect('/servicii?x=1')->assertPlainCookie('pg_consent');

        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === 'pg_consent');
        $this->assertFalse($cookie->isHttpOnly(), 'consent.js must be able to read it');
        $this->assertSame('lax', strtolower((string) $cookie->getSameSite()));
        $this->assertTrue($config->hasValidConsent(rawurlencode($cookie->getValue())));
        $this->assertSame(['p' => 0, 'a' => 0, 'm' => 0], json_decode($cookie->getValue(), true)['c']);

        $logs = ConsentLog::query()->get();
        $this->assertCount(3, $logs);
        $this->assertTrue($logs->every(fn (ConsentLog $log): bool => ! $log->granted && $log->source === 'cookie-banner:reject_all'));

        $response = $this->from(url('/'))->post('/pg/consent', ['version' => '3.0', 'action' => 'accept_all']);
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === 'pg_consent');
        $this->assertSame(['p' => 1, 'a' => 1, 'm' => 1], json_decode($cookie->getValue(), true)['c']);
        $this->assertSame(6, ConsentLog::query()->count());
    }

    public function test_form_fallback_never_redirects_off_site_and_ignores_outdated_or_invalid_posts(): void
    {
        app(Settings::class)->set('gdpr.cookie_policy_version', '3.0');

        $this->from('https://evil.example/phish')->post('/pg/consent', ['version' => '3.0', 'action' => 'accept_all'])
            ->assertRedirect('/');
        $this->assertSame(3, ConsentLog::query()->count());

        // Outdated version: nothing stored, no cookie.
        $response = $this->from(url('/contact'))->post('/pg/consent', ['version' => '1.0', 'action' => 'accept_all']);
        $response->assertRedirect('/contact')->assertCookieMissing('pg_consent');
        $this->assertSame(3, ConsentLog::query()->count());

        // "custom" needs the dialog (JS); the form accepts only the two all-or-nothing actions.
        $this->from(url('/contact'))->post('/pg/consent', ['version' => '3.0', 'action' => 'custom'])
            ->assertSessionHasErrors('action');
        $this->assertSame(3, ConsentLog::query()->count());
    }

    public function test_invalid_integration_ids_are_ignored(): void
    {
        $this->seedContent();
        app(Settings::class)->set('analytics.ga4_measurement_id', '"><script>alert(1)</script>');

        $html = (string) $this->get('/')->getContent();
        preg_match('#<script type="application/json" id="pg-config"[^>]*>(.*?)</script>#s', $html, $m);

        $this->assertNull(json_decode($m[1], true)['integrations']['ga4']);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function test_event_endpoint_stores_allow_listed_events_without_pii(): void
    {
        $this->postJson('/pg/event', [
            'name' => 'form_submit',
            'path' => '/cerere-oferta',
            'params' => ['form_key' => 'quote', 'email' => 'ion@example.com', 'service' => '0724222024', 'location' => 'hero'],
        ])->assertNoContent();

        $event = AnalyticsEvent::query()->where('name', 'form_submit')->firstOrFail();
        $stored = json_encode($event->toArray());

        $this->assertStringNotContainsString('ion@example.com', $stored);
        $this->assertStringNotContainsString('0724222024', $stored);
        $this->assertSame('quote', $event->meta['form_key'] ?? null);

        $this->postJson('/pg/event', ['name' => 'steal_data', 'params' => ['form_key' => 'x']])->assertNoContent();
        $this->assertSame(0, AnalyticsEvent::query()->where('name', 'steal_data')->count());
    }

    public function test_attribution_is_captured_in_the_session_and_sanitised(): void
    {
        $this->seedContent();

        $this->get('/servicii?utm_source=Google&utm_medium=cpc&utm_campaign=parbrize-2027&gclid=SECRETCLICKID', ['Referer' => 'https://www.google.com/search?q=parbriz'])->assertOk();
        $this->get('/contact')->assertOk();

        $request = Request::create('/cerere-oferta', 'POST');
        $request->setLaravelSession(app('session.store'));
        $data = Attribution::fromRequest($request);

        $this->assertSame('Google', $data['utm_source']);
        $this->assertSame('cpc', $data['utm_medium']);
        $this->assertSame('parbrize-2027', $data['utm_campaign']);
        $this->assertTrue($data['has_gclid']);
        $this->assertSame('/servicii', $data['landing_page']);
        $this->assertSame('Google', $data['first_touch']['utm_source']);
        $this->assertStringNotContainsString('SECRETCLICKID', json_encode($data), 'click ids are never stored, only their presence');
    }

    public function test_attribution_sanitiser_rejects_pii_markup_and_foreign_shapes(): void
    {
        $clean = Attribution::sanitize([
            'utm_source' => 'ion.popescu@example.com',
            'utm_medium' => '<script>alert(1)</script>',
            'utm_campaign' => '0724 222 024',
            'utm_term' => str_repeat('x', 400),
            'utm_content' => ['array'],
            'referrer_host' => 'https://evil.example/path?x=1',
            'landing_page' => 'https://evil.example/x',
            'has_gclid' => 'yes',
        ]);

        $this->assertNull($clean['utm_source']);
        $this->assertStringNotContainsString('<', (string) $clean['utm_medium']);
        $this->assertNull($clean['utm_campaign']);
        $this->assertNull($clean['utm_content']);
        $this->assertLessThanOrEqual(120, mb_strlen((string) $clean['utm_term']));
        $this->assertSame('/x', $clean['landing_page'], 'only the path survives');
        $this->assertNotSame('https://evil.example/path?x=1', $clean['referrer_host']);
        $this->assertSame(['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'has_gclid', 'has_fbclid', 'referrer_host', 'landing_page'], array_keys($clean));

        $request = Request::create('/cerere-oferta', 'POST', ['attribution' => ['utm_source' => 'newsletter', 'ft_utm_source' => 'facebook', 'landing_page' => '/blog']]);
        $data = Attribution::fromRequest($request);
        $this->assertSame('newsletter', $data['utm_source']);
        $this->assertSame('facebook', $data['first_touch']['utm_source']);
    }

    public function test_meta_conversions_api_is_off_unless_fully_configured_and_consented(): void
    {
        Http::fake();
        $api = app(MetaConversionsApi::class);

        $this->assertFalse($api->isConfigured());
        $this->assertFalse($api->send('Lead', 'evt-1', true, ['email' => 'ion@example.com']));

        $this->configureCapi();
        $this->assertTrue($api->isConfigured());
        $this->assertFalse($api->send('Lead', 'evt-1', false, ['email' => 'ion@example.com']), 'no marketing consent');
        $this->assertFalse($api->send('Lead', '', true, ['email' => 'ion@example.com']), 'no event id');
        $this->assertFalse($api->send('Purchase', 'evt-1', true, ['email' => 'ion@example.com']), 'event not allow-listed');
        $this->assertFalse($api->send('Lead', 'evt-1', true, []), 'no identifier');

        Http::assertNothingSent();
    }

    public function test_meta_conversions_api_sends_only_hashed_identifiers_with_the_dedupe_id(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);
        $this->configureCapi();

        $sent = app(MetaConversionsApi::class)->send('Lead', 'evt-42', true, [
            'email' => ' Ion.Popescu@Example.com ',
            'phone' => '0724 222 024',
        ], 'https://plasticandglass.test/solicitare-trimisa?email=ion@example.com&ref=PG-1', ['form_key' => 'quote', 'name' => 'Ion Popescu']);

        $this->assertTrue($sent);

        Http::assertSent(function ($request): bool {
            $body = json_encode($request->data());
            $event = $request['data'][0];

            return str_contains($request->url(), '/1234567890123/events')
                && $request->hasHeader('Authorization', 'Bearer capi-secret-token')
                && $event['event_id'] === 'evt-42'
                && $event['event_name'] === 'Lead'
                && $event['user_data']['em'] === [hash('sha256', 'ion.popescu@example.com')]
                && $event['user_data']['ph'] === [hash('sha256', '40724222024')]
                && ! str_contains($body, 'example.com')
                && ! str_contains($body, 'Popescu')
                && ! str_contains($body, '0724')
                && ! str_contains($request->url(), 'capi-secret-token');
        });

        $this->assertTrue(app(Settings::class)->isEncrypted('analytics.meta_capi_token'));
    }

    public function test_meta_conversions_api_failure_never_breaks_the_caller(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => 'bad'], 400)]);
        $this->configureCapi();

        $this->assertFalse(app(MetaConversionsApi::class)->send('Lead', 'evt-1', true, ['email' => 'ion@example.com']));
    }

    private function configureCapi(): void
    {
        $settings = app(Settings::class);
        $settings->set('analytics.meta_pixel_id', '1234567890123');
        $settings->set('analytics.meta_capi_enabled', true);
        $settings->setEncrypted('analytics.meta_capi_token', 'capi-secret-token');
    }
}
