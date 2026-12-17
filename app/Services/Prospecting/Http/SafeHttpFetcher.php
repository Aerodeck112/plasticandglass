<?php

namespace App\Services\Prospecting\Http;

use App\Services\Prospecting\ProspectingSettings;
use Closure;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The only way the Growth module talks to the outside world.
 *
 * Guards (all mandatory, applied to the first URL and again to every redirect hop):
 *  - scheme http/https only, no credentials in the URL, port 80/443 only;
 *  - the host is resolved and EVERY address must be public (see IpGuard); numeric host tricks are refused;
 *  - the connection is pinned to the vetted address (CURLOPT_RESOLVE), so a DNS answer that changes between
 *    the check and the connection (DNS rebinding) cannot reach an internal address;
 *  - redirects are followed manually (max 3) and re-validated;
 *  - connect/read timeouts, maximum body size, content-type allow-list;
 *  - identifying User-Agent, robots.txt, per-host delay, per-run and daily request budgets.
 */
class SafeHttpFetcher
{
    public const MAX_REDIRECTS = 3;

    public const MAX_BYTES = 1_572_864; // 1.5 MB

    public const ROBOTS_MAX_BYTES = 262_144;

    public const ALLOWED_PORTS = [80, 443];

    public const ALLOWED_TYPES = ['text/html', 'application/xhtml+xml', 'application/json', 'application/xml', 'text/xml', 'text/plain', 'text/csv'];

    public const UA_TOKEN = 'plasticandglassbot';

    protected int $requestsMade = 0;

    protected ?int $runBudget = null;

    /** @var array<string, float> host => microtime of the last request */
    protected array $lastRequestAt = [];

    /** @var array<string, RobotsTxt|false> host => parsed robots (false = unavailable → disallow) */
    protected array $robots = [];

    protected Closure $sleeper;

    public function __construct(
        protected DnsResolver $dns,
        protected HttpFactory $http,
        protected ProspectingSettings $settings,
        ?Closure $sleeper = null,
    ) {
        $this->sleeper = $sleeper ?? static function (int $milliseconds): void {
            usleep($milliseconds * 1000);
        };
    }

    /**
     * Limit the number of HTTP requests (robots.txt and redirect hops included) for the current run.
     */
    public function setRunBudget(?int $requests): static
    {
        $this->runBudget = $requests;
        $this->requestsMade = 0;

        return $this;
    }

    public function requestsMade(): int
    {
        return $this->requestsMade;
    }

    public function remainingRunBudget(): ?int
    {
        return $this->runBudget === null ? null : max(0, $this->runBudget - $this->requestsMade);
    }

    public function requestsToday(): int
    {
        return (int) Cache::get($this->dailyKey(), 0);
    }

    /**
     * @param  array{respect_robots?: bool, headers?: array<string, string>, accept?: string, max_bytes?: int}  $options
     *
     * @throws FetchException
     */
    public function fetch(string $url, array $options = []): FetchResult
    {
        $respectRobots = $options['respect_robots'] ?? true;
        $maxBytes = (int) ($options['max_bytes'] ?? self::MAX_BYTES);
        $redirects = [];
        $current = $url;

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $target = $this->validateUrl($current);

            if ($respectRobots && ! $this->allowedByRobots($target)) {
                throw new RobotsDisallowedException("robots.txt nu permite accesarea adresei {$target['url']}");
            }

            // Custom headers (API keys) are only ever sent to the originally configured host.
            $headers = $hop === 0 || $target['host'] === $this->validateUrl($url)['host'] ? ($options['headers'] ?? []) : [];

            [$status, $responseHeaders, $body] = $this->request($target, $headers, $options['accept'] ?? null, $maxBytes);

            if ($status >= 300 && $status < 400 && isset($responseHeaders['location'])) {
                if ($hop === self::MAX_REDIRECTS) {
                    throw new FetchFailedException('Prea multe redirecționări (maximum '.self::MAX_REDIRECTS.').');
                }

                $current = $this->resolveLocation($target, $responseHeaders['location']);
                $redirects[] = $current;

                continue;
            }

            $contentType = strtolower(trim(explode(';', $responseHeaders['content-type'] ?? '')[0]));

            if ($status >= 200 && $status < 300 && ! in_array($contentType, self::ALLOWED_TYPES, true)) {
                throw new FetchFailedException("Tip de conținut neacceptat: [{$contentType}].");
            }

            return new FetchResult($target['url'], $status, $contentType, $body, $redirects);
        }

        throw new FetchFailedException('Prea multe redirecționări.');
    }

    /**
     * Validate a URL without fetching it (used by forms to give early feedback).
     *
     * @return array{url: string, scheme: string, host: string, port: int, path: string, ip: string}
     *
     * @throws UnsafeUrlException
     */
    public function validateUrl(string $url): array
    {
        $url = trim($url);

        if ($url === '' || strlen($url) > 2000 || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            throw new UnsafeUrlException('Adresă URL invalidă.');
        }

        $parts = parse_url($url);

        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            throw new UnsafeUrlException('Adresă URL invalidă.');
        }

        $scheme = strtolower($parts['scheme']);

        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new UnsafeUrlException('Sunt permise doar adrese http/https.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeUrlException('Adresele cu utilizator/parolă nu sunt permise.');
        }

        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));

        if (! in_array($port, self::ALLOWED_PORTS, true)) {
            throw new UnsafeUrlException('Port nepermis (doar 80 și 443).');
        }

        $host = rtrim(strtolower($parts['host']), '.');
        $bareHost = trim($host, '[]');

        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            throw new UnsafeUrlException('Gazdă internă nepermisă.');
        }

        if (IpGuard::isAmbiguousNumericHost($bareHost)) {
            throw new UnsafeUrlException('Gazdă numerică ambiguă nepermisă.');
        }

        if (IpGuard::isIpLiteral($bareHost)) {
            $ips = [$bareHost];
        } else {
            if (! preg_match('/^[a-z0-9]([a-z0-9\-\.]*[a-z0-9])?$/', $host) || ! str_contains($host, '.')) {
                throw new UnsafeUrlException('Nume de gazdă invalid.');
            }

            $ips = $this->dns->resolve($host);

            if ($ips === []) {
                throw new UnsafeUrlException("Gazda [{$host}] nu poate fi rezolvată.");
            }
        }

        foreach ($ips as $ip) {
            if (! IpGuard::isPublic($ip)) {
                throw new UnsafeUrlException("Gazda [{$host}] indică o adresă IP internă sau rezervată.");
            }
        }

        $path = ($parts['path'] ?? '/') ?: '/';
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';
        $portPart = isset($parts['port']) ? ':'.$port : '';

        return [
            'url' => $scheme.'://'.$host.$portPart.$path.$query,
            'scheme' => $scheme,
            'host' => $host,
            'port' => $port,
            'path' => $path.$query,
            'ip' => $ips[0],
        ];
    }

    /**
     * @param  array{url: string, scheme: string, host: string, port: int, path: string, ip: string}  $target
     */
    public function allowedByRobots(array $target): bool
    {
        $robots = $this->robotsFor($target);

        if ($robots === false) {
            return false;
        }

        return $robots->isAllowed($target['path'], self::UA_TOKEN);
    }

    /**
     * @param  array{url: string, scheme: string, host: string, port: int, path: string, ip: string}  $target
     */
    protected function robotsFor(array $target): RobotsTxt|false
    {
        $key = $target['scheme'].'://'.$target['host'];

        if (array_key_exists($key, $this->robots)) {
            return $this->robots[$key];
        }

        $cacheKey = 'growth:robots:'.sha1($key);
        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            return $this->robots[$key] = $cached['ok'] ? new RobotsTxt($cached['body']) : false;
        }

        $robotsTarget = ['url' => $key.'/robots.txt', 'path' => '/robots.txt'] + $target;

        try {
            [$status, , $body] = $this->request($robotsTarget, [], 'text/plain', self::ROBOTS_MAX_BYTES);
        } catch (BudgetExceededException $e) {
            throw $e;
        } catch (FetchException) {
            $status = 599;
            $body = '';
        }

        // RFC 9309: 4xx (and redirects we do not follow here) = no restrictions; 5xx / unreachable = assume disallowed.
        $ok = $status < 500;
        $body = $status >= 200 && $status < 300 ? $body : '';

        Cache::put($cacheKey, ['ok' => $ok, 'body' => $body], now()->addHours($ok ? 24 : 1));

        return $this->robots[$key] = $ok ? new RobotsTxt($body) : false;
    }

    /**
     * One guarded HTTP GET (no redirect following).
     *
     * @param  array{url: string, scheme: string, host: string, port: int, path: string, ip: string}  $target
     * @param  array<string, string>  $headers
     * @return array{0: int, 1: array<string, string>, 2: string}
     */
    protected function request(array $target, array $headers, ?string $accept, int $maxBytes): array
    {
        $this->consumeBudget();
        $this->throttle($target);

        $curl = [];

        if (defined('CURLOPT_RESOLVE')) {
            $ip = str_contains($target['ip'], ':') ? '['.$target['ip'].']' : $target['ip'];
            $curl[CURLOPT_RESOLVE] = [trim($target['host'], '[]').':'.$target['port'].':'.$ip];
        }

        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTP')) {
            $curl[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }

        try {
            $response = $this->http
                ->withHeaders(array_merge([
                    'User-Agent' => $this->settings->botUserAgent(),
                    'Accept' => $accept ?? 'text/html,application/xhtml+xml,application/json;q=0.9,text/plain;q=0.8',
                    'Accept-Language' => 'ro,en;q=0.8',
                ], $headers))
                ->withOptions([
                    'allow_redirects' => false,
                    'stream' => true,
                    'verify' => true,
                    'http_errors' => false,
                    'proxy' => '',
                    'curl' => $curl,
                ])
                ->connectTimeout(5)
                ->timeout(12)
                ->get($target['url']);

            $declared = (int) $response->header('Content-Length');

            if ($declared > $maxBytes) {
                throw new FetchFailedException('Răspuns prea mare.');
            }

            $stream = $response->toPsrResponse()->getBody();
            $body = '';

            while (! $stream->eof()) {
                $body .= $stream->read(16384);

                if (strlen($body) > $maxBytes) {
                    $stream->close();

                    throw new FetchFailedException('Răspuns prea mare.');
                }
            }

            $responseHeaders = [];

            foreach ($response->headers() as $name => $values) {
                $responseHeaders[strtolower($name)] = (string) ($values[0] ?? '');
            }

            return [$response->status(), $responseHeaders, $body];
        } catch (FetchException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new FetchFailedException('Cererea a eșuat: '.class_basename($e), 0, $e);
        } finally {
            $this->lastRequestAt[$target['host']] = microtime(true);
        }
    }

    protected function consumeBudget(): void
    {
        if ($this->runBudget !== null && $this->requestsMade >= $this->runBudget) {
            throw new BudgetExceededException('Limita de cereri HTTP pe rulare a fost atinsă.');
        }

        $daily = $this->settings->int('http_daily_budget');

        if ($daily > 0 && $this->requestsToday() >= $daily) {
            throw new BudgetExceededException('Bugetul zilnic de cereri HTTP a fost atins.');
        }

        $this->requestsMade++;
        Cache::add($this->dailyKey(), 0, now()->addDays(2));
        Cache::increment($this->dailyKey());
    }

    /**
     * @param  array{url: string, scheme: string, host: string, port: int, path: string, ip: string}  $target
     */
    protected function throttle(array $target): void
    {
        $host = $target['host'];

        if (! isset($this->lastRequestAt[$host])) {
            return;
        }

        $delayMs = $this->settings->int('http_host_delay_ms', 0, 60000);
        $robots = $this->robots[$target['scheme'].'://'.$host] ?? null;

        if ($robots instanceof RobotsTxt && ($crawlDelay = $robots->crawlDelay(self::UA_TOKEN)) !== null) {
            $delayMs = max($delayMs, (int) min(30000, $crawlDelay * 1000));
        }

        $elapsedMs = (int) ((microtime(true) - $this->lastRequestAt[$host]) * 1000);

        if ($elapsedMs < $delayMs) {
            ($this->sleeper)($delayMs - $elapsedMs);
        }
    }

    /**
     * @param  array{url: string, scheme: string, host: string, port: int, path: string, ip: string}  $base
     */
    protected function resolveLocation(array $base, string $location): string
    {
        $location = trim($location);

        if (preg_match('#^[a-z][a-z0-9+.\-]*://#i', $location)) {
            return $location;
        }

        $origin = $base['scheme'].'://'.$base['host'].(in_array($base['port'], [80, 443], true) && ! str_contains($base['url'], ':'.$base['port']) ? '' : ':'.$base['port']);

        if (str_starts_with($location, '//')) {
            return $base['scheme'].':'.$location;
        }

        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }

        $dir = preg_replace('#/[^/]*$#', '/', explode('?', $base['path'])[0]) ?: '/';

        return $origin.$dir.$location;
    }

    protected function dailyKey(): string
    {
        return 'growth:http-budget:'.now()->format('Y-m-d');
    }
}
