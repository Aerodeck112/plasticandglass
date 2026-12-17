<?php

namespace Tests\Unit\Growth;

use App\Services\Prospecting\Http\IpGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IpGuardTest extends TestCase
{
    #[DataProvider('blocked')]
    public function test_internal_and_reserved_addresses_are_not_public(string $ip): void
    {
        $this->assertFalse(IpGuard::isPublic($ip), $ip);
    }

    #[DataProvider('allowed')]
    public function test_public_addresses_are_allowed(string $ip): void
    {
        $this->assertTrue(IpGuard::isPublic($ip), $ip);
    }

    public static function blocked(): array
    {
        return array_map(fn ($ip) => [$ip], [
            '127.0.0.1', '127.255.255.254', '10.0.0.1', '10.255.255.255', '172.16.0.1', '172.31.255.255', '192.168.1.1',
            '169.254.169.254', '169.254.0.1', '0.0.0.0', '100.64.0.1', '192.0.2.1', '198.18.0.1', '198.51.100.7', '203.0.113.9',
            '224.0.0.1', '240.0.0.1', '255.255.255.255',
            '::1', '::', 'fe80::1', 'fc00::1', 'fd12:3456:789a::1', 'ff02::1', '2001:db8::1',
            '::ffff:127.0.0.1', '::ffff:10.0.0.1', '::ffff:169.254.169.254', '::127.0.0.1', '64:ff9b::7f00:1', '2002:7f00:1::1', '2002:a9fe:a9fe::1',
            'fe80::1%eth0', '[::1]', 'not-an-ip', '',
        ]);
    }

    public static function allowed(): array
    {
        return array_map(fn ($ip) => [$ip], ['93.184.216.34', '8.8.8.8', '172.32.0.1', '172.15.255.255', '2a00:1450:4001:81b::200e', '2606:4700:4700::1111']);
    }

    public function test_ambiguous_numeric_hosts_are_detected(): void
    {
        foreach (['2130706433', '0x7f000001', '0177.0.0.1', '127.1', '0x7f.0.0.1', '017700000001', '10.1'] as $host) {
            $this->assertTrue(IpGuard::isAmbiguousNumericHost($host), $host);
        }

        foreach (['example.com', '1and1.ro', '93.184.216.34', 'a1.b2.ro'] as $host) {
            $this->assertFalse(IpGuard::isAmbiguousNumericHost($host), $host);
        }
    }

    public function test_cidr_matching(): void
    {
        $this->assertTrue(IpGuard::inCidr('172.20.5.4', '172.16.0.0/12'));
        $this->assertFalse(IpGuard::inCidr('172.32.5.4', '172.16.0.0/12'));
        $this->assertTrue(IpGuard::inCidr('fdff::1', 'fc00::/7'));
        $this->assertFalse(IpGuard::inCidr('10.0.0.1', 'fc00::/7'));
    }
}
