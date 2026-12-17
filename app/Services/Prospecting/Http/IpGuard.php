<?php

namespace App\Services\Prospecting\Http;

/**
 * Decides whether an IP address is a public, routable unicast address.
 * Everything private, loopback, link-local, CGNAT, multicast, documentation or otherwise reserved is rejected,
 * for IPv4 and IPv6 (including IPv4 embedded in IPv6: mapped, compatible, NAT64, 6to4, Teredo).
 */
class IpGuard
{
    protected const BLOCKED_V4 = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
        '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24',
        '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
    ];

    protected const BLOCKED_V6 = [
        '::/128', '::1/128', '::ffff:0:0/96', '::/96', '64:ff9b::/96', '64:ff9b:1::/48', '100::/64', '2001::/23', '2001:db8::/32',
        '2002::/16', 'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8',
    ];

    public static function isPublic(string $ip): bool
    {
        $ip = trim($ip, "[] \t\n\r\0\x0B");

        // Zone identifiers (fe80::1%eth0) are never acceptable.
        if (str_contains($ip, '%')) {
            return false;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return ! self::inAny($ip, self::BLOCKED_V4);
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $embedded = self::embeddedIpv4($ip);

            if ($embedded !== null && self::inAny($embedded, self::BLOCKED_V4)) {
                return false;
            }

            return ! self::inAny($ip, self::BLOCKED_V6);
        }

        return false;
    }

    public static function isIpLiteral(string $host): bool
    {
        return filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false;
    }

    /**
     * Hosts such as "2130706433", "0x7f000001", "0177.0.0.1" or "127.1" are interpreted as IPv4 by inet_aton()
     * in many HTTP stacks. They are never legitimate company websites, so they are refused outright.
     */
    public static function isAmbiguousNumericHost(string $host): bool
    {
        $host = rtrim(mb_strtolower($host), '.');

        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP)) {
            return false;
        }

        return (bool) preg_match('/^(0x[0-9a-f]*|[0-9]+)(\.(0x[0-9a-f]*|[0-9]+)){0,3}$/', $host);
    }

    /**
     * @param  array<int, string>  $cidrs
     */
    protected static function inAny(string $ip, array $cidrs): bool
    {
        foreach ($cidrs as $cidr) {
            if (self::inCidr($ip, $cidr)) {
                return true;
            }
        }

        return false;
    }

    public static function inCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = explode('/', $cidr);
        $ipBin = @inet_pton($ip);
        $subnetBin = @inet_pton($subnet);

        if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin)) {
            return false;
        }

        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        $remainder = $bits % 8;

        if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subnetBin, 0, $bytes)) {
            return false;
        }

        if ($remainder === 0) {
            return true;
        }

        $mask = chr((0xFF << (8 - $remainder)) & 0xFF);

        return ($ipBin[$bytes] & $mask) === ($subnetBin[$bytes] & $mask);
    }

    /**
     * IPv4 address carried inside an IPv6 address (mapped / compatible / NAT64 / 6to4), if any.
     */
    protected static function embeddedIpv4(string $ip): ?string
    {
        $bin = @inet_pton($ip);

        if ($bin === false || strlen($bin) !== 16) {
            return null;
        }

        // ::ffff:a.b.c.d, ::a.b.c.d and 64:ff9b::a.b.c.d keep the IPv4 address in the last 4 bytes.
        if (self::inCidr($ip, '::ffff:0:0/96') || self::inCidr($ip, '::/96') || self::inCidr($ip, '64:ff9b::/96')) {
            return inet_ntop(substr($bin, 12, 4)) ?: null;
        }

        // 2002:AABB:CCDD::/48 (6to4) keeps it in bytes 2..5.
        if (self::inCidr($ip, '2002::/16')) {
            return inet_ntop(substr($bin, 2, 4)) ?: null;
        }

        return null;
    }
}
