<?php

namespace Tests\Feature\Growth;

use App\Services\Prospecting\Http\BudgetExceededException;
use App\Services\Prospecting\Http\FetchFailedException;
use App\Services\Prospecting\Http\RobotsDisallowedException;
use App\Services\Prospecting\Http\SafeHttpFetcher;
use App\Services\Prospecting\Http\UnsafeUrlException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

class SafeHttpFetcherTest extends GrowthTestCase
{
    #[DataProvider('unsafeUrls')]
    public function test_unsafe_urls_are_rejected_before_any_request(string $url): void
    {
        Http::fake();

        try {
            $this->fetcher()->fetch($url);
            $this->fail("Expected UnsafeUrlException for {$url}");
        } catch (UnsafeUrlException) {
            Http::assertNothingSent();
        }
    }

    public static function unsafeUrls(): array
    {
        return array_map(fn ($u) => [$u], [
            'http://127.0.0.1/', 'http://127.0.0.1:80/admin', 'http://10.0.0.5/', 'http://172.16.3.4/', 'http://192.168.0.1/',
            'http://169.254.169.254/latest/meta-data/', 'http://[::1]/', 'http://[fe80::1]/', 'http://[fc00::1]/',
            'http://[::ffff:127.0.0.1]/', 'http://[::ffff:169.254.169.254]/', 'http://0.0.0.0/',
            'http://2130706433/', 'http://0x7f000001/', 'http://0177.0.0.1/', 'http://127.1/', 'http://0x7f.0.0.1/',
            'http://localhost/', 'http://app.localhost/', 'http://intranet/', 'http://server.local/', 'http://db.internal/',
            'ftp://example.com/', 'file:///etc/passwd', 'gopher://example.com/', 'javascript:alert(1)',
            'http://user:pass@example.com/', 'http://example.com@127.0.0.1/',
            'http://example.com:8080/', 'https://example.com:22/', 'http://example.com:6379/',
            'http://exa mple.com/', "http://example.com/\r\nHost: evil", 'http://', 'not a url', '',
        ]);
    }

    public function test_hostname_resolving_to_a_private_address_is_rejected(): void
    {
        Http::fake();
        $this->dns['rebind.example.com'] = ['10.0.0.7'];
        $this->dns['mixed.example.com'] = ['93.184.216.34', '127.0.0.1'];
        $this->dns['v6.example.com'] = ['::1'];
        $this->dns['nxdomain.example.com'] = [];

        foreach (['rebind', 'mixed', 'v6', 'nxdomain'] as $host) {
            try {
                $this->fetcher()->fetch("https://{$host}.example.com/");
                $this->fail("Expected rejection for {$host}");
            } catch (UnsafeUrlException) {
                $this->addToAssertionCount(1);
            }
        }

        Http::assertNothingSent();
    }

    public function test_redirect_to_a_private_address_is_blocked_dns_rebinding_style(): void
    {
        // First answer is public, the redirect target resolves to the metadata address.
        $this->dns['evil.example.com'] = ['169.254.169.254'];

        Http::fake([
            'https://ok.example.com/robots.txt' => Http::response('', 404),
            'https://ok.example.com/start' => Http::response('', 302, ['Location' => 'http://evil.example.com/latest/meta-data/']),
            '*' => Http::response('SECRET', 200, ['Content-Type' => 'text/html']),
        ]);

        $this->expectException(UnsafeUrlException::class);

        try {
            $this->fetcher()->fetch('https://ok.example.com/start');
        } finally {
            Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'evil.example.com'));
        }
    }

    public function test_redirect_to_an_ip_literal_or_other_scheme_is_blocked(): void
    {
        foreach (['http://127.0.0.1/x', 'file:///etc/passwd', 'http://2130706433/', '//10.0.0.1/x'] as $i => $location) {
            Http::fake([
                "https://site{$i}.example.com/robots.txt" => Http::response('', 404),
                "https://site{$i}.example.com/" => Http::response('', 301, ['Location' => $location]),
            ]);

            try {
                $this->fetcher()->fetch("https://site{$i}.example.com/");
                $this->fail("Expected rejection for redirect to {$location}");
            } catch (UnsafeUrlException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_follows_at_most_three_redirects_manually(): void
    {
        Http::fake([
            'https://hop.example.com/robots.txt' => Http::response('', 404),
            'https://hop.example.com/a' => Http::response('', 302, ['Location' => '/b']),
            'https://hop.example.com/b' => Http::response('', 302, ['Location' => 'c']),
            'https://hop.example.com/c' => Http::response('', 302, ['Location' => 'https://hop.example.com/d']),
            'https://hop.example.com/d' => Http::response('<html>final</html>', 200, ['Content-Type' => 'text/html; charset=utf-8']),
        ]);

        $result = $this->fetcher()->fetch('https://hop.example.com/a');

        $this->assertSame('https://hop.example.com/d', $result->url);
        $this->assertCount(3, $result->redirects);
        $this->assertTrue($result->isHtml());

        Http::fake([
            'https://loop.example.com/robots.txt' => Http::response('', 404),
            'https://loop.example.com/*' => Http::response('', 302, ['Location' => '/again']),
        ]);

        $this->expectException(FetchFailedException::class);
        $this->fetcher()->fetch('https://loop.example.com/start');
    }

    public function test_requests_disable_automatic_redirects_and_identify_the_bot(): void
    {
        settings()->set('company.website', 'https://www.plasticandglass.ro');

        Http::fake(['*' => Http::response('<html></html>', 200, ['Content-Type' => 'text/html'])]);

        $this->fetcher()->fetch('https://ua.example.com/pagina');

        Http::assertSent(function (Request $request, $response) {
            return str_contains($request->header('User-Agent')[0] ?? '', 'PlasticAndGlassBot')
                && str_contains($request->header('User-Agent')[0] ?? '', 'https://www.plasticandglass.ro');
        });
    }

    public function test_content_type_allow_list_and_body_size_limit(): void
    {
        Http::fake([
            'https://types.example.com/robots.txt' => Http::response('', 404),
            'https://types.example.com/image' => Http::response('binary', 200, ['Content-Type' => 'image/png']),
            'https://types.example.com/exe' => Http::response('MZ', 200, ['Content-Type' => 'application/octet-stream']),
            'https://types.example.com/big' => Http::response(str_repeat('a', SafeHttpFetcher::MAX_BYTES + 10), 200, ['Content-Type' => 'text/html']),
            'https://types.example.com/declared' => Http::response('x', 200, ['Content-Type' => 'text/html', 'Content-Length' => (string) (50 * 1024 * 1024)]),
            'https://types.example.com/json' => Http::response('{"a":1}', 200, ['Content-Type' => 'application/json']),
        ]);

        foreach (['image', 'exe', 'big', 'declared'] as $path) {
            try {
                $this->fetcher()->fetch("https://types.example.com/{$path}");
                $this->fail("Expected failure for {$path}");
            } catch (FetchFailedException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(['a' => 1], $this->fetcher()->fetch('https://types.example.com/json')->json());
    }

    public function test_robots_txt_is_obeyed_and_cached(): void
    {
        Http::fake([
            'https://robots.example.com/robots.txt' => Http::response("User-agent: *\nDisallow: /privat\n", 200, ['Content-Type' => 'text/plain']),
            'https://robots.example.com/*' => Http::response('<html>ok</html>', 200, ['Content-Type' => 'text/html']),
        ]);

        $this->assertTrue($this->fetcher()->fetch('https://robots.example.com/public')->ok());

        try {
            $this->fetcher()->fetch('https://robots.example.com/privat/date');
            $this->fail('Expected RobotsDisallowedException');
        } catch (RobotsDisallowedException) {
            Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/privat'));
        }

        Http::assertSentCount(2); // robots.txt once + /public
    }

    public function test_unavailable_robots_txt_means_disallowed_and_missing_means_allowed(): void
    {
        Http::fake([
            'https://down.example.com/robots.txt' => Http::response('oops', 503),
            'https://none.example.com/robots.txt' => Http::response('', 404),
            '*' => Http::response('<html></html>', 200, ['Content-Type' => 'text/html']),
        ]);

        $this->assertTrue($this->fetcher()->fetch('https://none.example.com/')->ok());

        $this->expectException(RobotsDisallowedException::class);
        $this->fetcher()->fetch('https://down.example.com/');
    }

    public function test_per_host_delay_and_crawl_delay(): void
    {
        settings()->set('b2b.http_host_delay_ms', 1500);

        Http::fake([
            'https://slow.example.com/robots.txt' => Http::response("User-agent: *\nCrawl-delay: 4\n", 200, ['Content-Type' => 'text/plain']),
            '*' => Http::response('<html></html>', 200, ['Content-Type' => 'text/html']),
        ]);

        $this->fetcher()->fetch('https://slow.example.com/a');
        $this->fetcher()->fetch('https://slow.example.com/b');

        $this->assertNotEmpty($this->sleeps);
        $this->assertGreaterThan(3000, max($this->sleeps)); // crawl-delay (4 s) wins over the configured 1.5 s
        $this->assertLessThanOrEqual(4000, max($this->sleeps));
    }

    public function test_run_budget_and_daily_budget(): void
    {
        Http::fake(['*' => Http::response('<html></html>', 200, ['Content-Type' => 'text/html'])]);

        $fetcher = $this->fetcher()->setRunBudget(2);
        $fetcher->fetch('https://budget.example.com/a'); // robots + page = 2 requests

        try {
            $fetcher->fetch('https://budget.example.com/b');
            $this->fail('Expected BudgetExceededException');
        } catch (BudgetExceededException) {
            $this->assertSame(2, $fetcher->requestsMade());
            $this->assertSame(0, $fetcher->remainingRunBudget());
        }

        settings()->set('b2b.http_daily_budget', 3);
        $fetcher->setRunBudget(null);
        $fetcher->fetch('https://budget.example.com/c'); // third request of the day

        $this->expectException(BudgetExceededException::class);
        $fetcher->fetch('https://budget.example.com/d');
    }

    public function test_custom_headers_are_not_forwarded_to_another_host_on_redirect(): void
    {
        Http::fake([
            'https://api.example.com/v1' => Http::response('', 302, ['Location' => 'https://other.example.net/steal']),
            'https://other.example.net/steal' => Http::response('{}', 200, ['Content-Type' => 'application/json']),
        ]);

        $this->fetcher()->fetch('https://api.example.com/v1', ['respect_robots' => false, 'headers' => ['X-Api-Key' => 'secret-key']]);

        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.example.com/v1' && $r->hasHeader('X-Api-Key', 'secret-key'));
        Http::assertSent(fn (Request $r) => $r->url() === 'https://other.example.net/steal' && ! $r->hasHeader('X-Api-Key'));
    }
}
