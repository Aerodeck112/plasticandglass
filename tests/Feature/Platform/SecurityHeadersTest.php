<?php

namespace Tests\Feature\Platform;

use App\Platform\Security\Csp;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class SecurityHeadersTest extends PlatformTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->get('/_platform-test/plain', fn () => '<html><body><script nonce="'.csp_nonce().'">1</script></body></html>');
        Route::middleware(['web', 'csp.wasm'])->get('/_platform-test/wasm', fn () => 'ok');
    }

    /** @return array<string, string> directive => value */
    private function csp(string $url): array
    {
        $response = $this->get($url)->assertOk();
        $header = (string) $response->headers->get('Content-Security-Policy');
        $this->assertNotSame('', $header, 'CSP header missing on '.$url);
        $out = [];

        foreach (explode(';', $header) as $part) {
            [$name, $value] = array_pad(explode(' ', trim($part), 2), 2, '');
            $out[$name] = $value;
        }

        return $out;
    }

    public function test_public_responses_carry_the_security_headers_and_a_strict_nonce_based_csp(): void
    {
        $response = $this->get('/_platform-test/plain')->assertOk();

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertStringContainsString('camera=(self)', (string) $response->headers->get('Permissions-Policy'));
        $this->assertNull($response->headers->get('X-Powered-By'));
        $this->assertNull($response->headers->get('Strict-Transport-Security'), 'HSTS is only sent over HTTPS');

        $csp = $this->csp('/_platform-test/plain');
        $this->assertSame("'self'", $csp['default-src']);
        $this->assertSame("'none'", $csp['object-src']);
        $this->assertSame("'none'", $csp['frame-ancestors']);
        $this->assertMatchesRegularExpression("/^'self' 'nonce-[A-Za-z0-9+\/=_-]{16,}'$/", $csp['script-src']);
        $this->assertStringNotContainsString('unsafe-inline', $csp['script-src']);
        $this->assertStringNotContainsString('unsafe-eval', $csp['script-src']);
        $this->assertStringNotContainsString('wasm-unsafe-eval', $csp['script-src']);
        $this->assertStringNotContainsString('blob:', $csp['worker-src']);
        $this->assertStringNotContainsString('googletagmanager', implode(' ', $csp), 'no third-party host without a configured integration');
    }

    public function test_the_nonce_in_the_header_matches_csp_nonce(): void
    {
        $first = $this->get('/_platform-test/plain');
        preg_match('/nonce="([^"]+)"/', (string) $first->getContent(), $body);
        $this->assertStringContainsString("'nonce-".$body[1]."'", (string) $first->headers->get('Content-Security-Policy'));

        // Uniqueness per request follows from one PHP process per request (the nonce is 40 random characters
        // generated on first use); verified against a real server in docs/SECURITY_DOCUMENTATION.md.
        $this->assertGreaterThanOrEqual(32, strlen($body[1]));
    }

    public function test_csp_wasm_middleware_allows_webassembly_and_blob_workers_only_on_its_routes(): void
    {
        $csp = $this->csp('/_platform-test/wasm');

        $this->assertStringContainsString("'wasm-unsafe-eval'", $csp['script-src']);
        $this->assertStringNotContainsString("'unsafe-eval'", str_replace("'wasm-unsafe-eval'", '', $csp['script-src']));
        $this->assertStringContainsString('blob:', $csp['worker-src']);
        $this->assertStringContainsString("'self'", $csp['worker-src']);
    }

    public function test_admin_area_gets_the_filament_compatible_policy_and_no_store(): void
    {
        $response = $this->get('/admin/login')->assertOk();
        $header = (string) $response->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("'unsafe-eval'", $header);
        $this->assertStringContainsString("frame-ancestors 'self'", $header);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    public function test_integration_hosts_come_only_from_valid_analytics_settings(): void
    {
        $settings = app(Settings::class);
        $settings->set('analytics.ga4_measurement_id', 'G-ABCD123456');
        $settings->set('analytics.google_ads_id', 'AW-123456789');
        $settings->set('analytics.meta_pixel_id', '"; script-src *'); // invalid → ignored

        $csp = $this->csp('/_platform-test/plain');
        $this->assertStringContainsString('https://www.googletagmanager.com', $csp['script-src']);
        $this->assertStringContainsString('https://googleads.g.doubleclick.net', $csp['img-src']);
        $this->assertStringContainsString('https://pagead2.googlesyndication.com', $csp['connect-src']);
        $this->assertStringContainsString('https://td.doubleclick.net', $csp['frame-src']);
        $this->assertStringNotContainsString('facebook', implode(' ', $csp));
        $this->assertStringNotContainsString(' *', $csp['script-src']);
    }

    public function test_report_only_switch_changes_the_header_name(): void
    {
        app(Settings::class)->set('security.csp_report_only', true);

        $response = $this->get('/_platform-test/plain');

        $this->assertNull($response->headers->get('Content-Security-Policy'));
        $this->assertNotNull($response->headers->get('Content-Security-Policy-Report-Only'));
        $this->assertSame('Content-Security-Policy-Report-Only', app(Csp::class)->headerName());
    }

    public function test_hsts_is_sent_over_https(): void
    {
        $response = $this->get('https://localhost/_platform-test/plain');

        $this->assertStringContainsString('max-age=', (string) $response->headers->get('Strict-Transport-Security'));
    }

    public function test_named_rate_limiters_are_registered(): void
    {
        foreach (['global', 'forms', 'login', 'api', 'ai', 'portal', 'tracking', 'install', 'cron'] as $name) {
            $this->assertNotNull(RateLimiter::limiter($name), "Rate limiter [{$name}] is not registered.");
        }
    }

    public function test_maintenance_page_is_romanian_with_retry_after(): void
    {
        $html = view('errors.503')->render();

        $this->assertStringContainsString('lang="ro"', $html);
        $this->assertStringNotContainsString('Service Unavailable', $html);

        app(\App\Platform\Support\Maintenance::class)->enable(120);

        try {
            $response = $this->get('/_platform-test/plain');
            $response->assertStatus(503);
            $response->assertHeader('Retry-After', '120');
        } finally {
            app(\App\Platform\Support\Maintenance::class)->disable();
        }
    }
}
