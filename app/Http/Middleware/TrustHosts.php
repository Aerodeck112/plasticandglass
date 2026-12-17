<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustHosts as Middleware;

/**
 * Host header allow-list (production only): the APP_URL host, its www/non-www twin (so the canonical
 * redirect can answer) and config('platform.security.trusted_hosts').
 */
class TrustHosts extends Middleware
{
    /**
     * @return array<int, string>
     */
    public function hosts(): array
    {
        $host = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        if ($host === '') {
            return [];
        }

        $bare = preg_replace('/^www\./', '', $host);
        $hosts = ['^'.preg_quote((string) $bare, '/').'$', '^www\.'.preg_quote((string) $bare, '/').'$'];

        foreach (array_filter(array_map('trim', explode(',', (string) config('platform.security.trusted_hosts', '')))) as $extra) {
            $hosts[] = '^'.preg_quote(strtolower($extra), '/').'$';
        }

        return $hosts;
    }

    protected function shouldSpecifyTrustedHosts()
    {
        return app()->environment('production')
            && app(\App\Platform\Install\InstallState::class)->isInstalled()
            && $this->hosts() !== [];
    }
}
