<?php

namespace App\Services\System;

use Closure;
use Throwable;

/**
 * SPF / DKIM / DMARC lookup for a sending domain (DNS TXT records).
 *
 * The resolver is injectable (tests, hosts where dns_get_record() is disabled):
 * fn (string $host): ?array<int, string>  – TXT strings, [] when none, null when the lookup is impossible.
 */
class DnsChecker
{
    public const COMMON_DKIM_SELECTORS = ['default', 'mail', 'google', 'selector1', 'selector2', 'k1', 'dkim', 'smtp'];

    protected ?Closure $resolver = null;

    public function resolveUsing(?Closure $resolver): static
    {
        $this->resolver = $resolver;

        return $this;
    }

    public static function domainOf(?string $email): ?string
    {
        if (blank($email) || ! str_contains((string) $email, '@')) {
            return null;
        }

        $domain = mb_strtolower(trim(substr((string) $email, strrpos((string) $email, '@') + 1)));

        return preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain) ? $domain : null;
    }

    /**
     * @return array{
     *   domain: string, available: bool,
     *   spf: array{status: string, records: array<int, string>},
     *   dkim: array{status: string, records: array<int, string>, selector: ?string, checked: array<int, string>},
     *   dmarc: array{status: string, records: array<int, string>}
     * }
     */
    public function check(string $domain, ?string $dkimSelector = null): array
    {
        $domain = mb_strtolower(trim($domain));

        $root = $this->txt($domain);

        if ($root === null) {
            return [
                'domain' => $domain,
                'available' => false,
                'spf' => ['status' => 'unknown', 'records' => []],
                'dkim' => ['status' => 'unknown', 'records' => [], 'selector' => null, 'checked' => []],
                'dmarc' => ['status' => 'unknown', 'records' => []],
            ];
        }

        $spf = array_values(array_filter($root, fn (string $r): bool => str_starts_with(strtolower($r), 'v=spf1')));
        $dmarc = array_values(array_filter($this->txt('_dmarc.'.$domain) ?? [], fn (string $r): bool => str_starts_with(strtolower($r), 'v=dmarc1')));

        $selectors = filled($dkimSelector)
            ? [trim((string) $dkimSelector)]
            : self::COMMON_DKIM_SELECTORS;

        $dkim = [];
        $foundSelector = null;

        foreach ($selectors as $selector) {
            if (! preg_match('/^[A-Za-z0-9._-]{1,63}$/', $selector)) {
                continue;
            }

            $records = array_values(array_filter(
                $this->txt($selector.'._domainkey.'.$domain) ?? [],
                fn (string $r): bool => str_contains(strtolower($r), 'v=dkim1') || str_contains(strtolower($r), 'p='),
            ));

            if ($records !== []) {
                $dkim = $records;
                $foundSelector = $selector;
                break;
            }
        }

        return [
            'domain' => $domain,
            'available' => true,
            'spf' => ['status' => match (true) {
                count($spf) === 1 => 'ok',
                count($spf) > 1 => 'multiple',
                default => 'missing',
            }, 'records' => $spf],
            'dkim' => [
                'status' => $dkim !== [] ? 'ok' : (filled($dkimSelector) ? 'missing' : 'not_found'),
                'records' => $dkim,
                'selector' => $foundSelector,
                'checked' => $selectors,
            ],
            'dmarc' => ['status' => match (true) {
                count($dmarc) === 1 => 'ok',
                count($dmarc) > 1 => 'multiple',
                default => 'missing',
            }, 'records' => $dmarc],
        ];
    }

    /**
     * @return array<int, string>|null
     */
    protected function txt(string $host): ?array
    {
        if ($this->resolver) {
            $result = ($this->resolver)($host);

            return $result === null ? null : array_values(array_map('strval', $result));
        }

        if (! function_exists('dns_get_record')) {
            return null;
        }

        try {
            $records = @dns_get_record($host, DNS_TXT);
        } catch (Throwable) {
            return null;
        }

        if ($records === false) {
            // Lookup failure and NXDOMAIN are indistinguishable here; treat as "no record".
            return [];
        }

        $out = [];

        foreach ($records as $record) {
            $text = $record['txt'] ?? (isset($record['entries']) ? implode('', (array) $record['entries']) : null);

            if (is_string($text) && $text !== '') {
                $out[] = $text;
            }
        }

        return $out;
    }
}
