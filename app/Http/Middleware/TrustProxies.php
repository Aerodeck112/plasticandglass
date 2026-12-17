<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;

/**
 * Trusted proxies from config('platform.security.trusted_proxies') (.env TRUSTED_PROXIES).
 * Empty = trust none (default on plain cPanel). "*" = trust the connecting proxy (Cloudflare etc.).
 */
class TrustProxies extends Middleware
{
    protected function proxies()
    {
        $value = trim((string) config('platform.security.trusted_proxies', ''));

        if ($value === '') {
            return null;
        }

        return $value === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $value))));
    }
}
