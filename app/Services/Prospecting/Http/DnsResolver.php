<?php

namespace App\Services\Prospecting\Http;

interface DnsResolver
{
    /**
     * All A and AAAA addresses of a host name (empty array when it does not resolve).
     *
     * @return array<int, string>
     */
    public function resolve(string $host): array;
}
