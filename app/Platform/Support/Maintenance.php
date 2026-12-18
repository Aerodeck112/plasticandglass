<?php

namespace App\Platform\Support;

use Illuminate\Foundation\Http\MaintenanceModeBypassCookie;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Programmatic maintenance mode (no artisan / exec). Visitors get the Romanian 503 page
 * (resources/views/errors/503.blade.php) with Retry-After; the paths in EXCEPT keep working so the
 * administrator who started a restore/update can finish it.
 */
class Maintenance
{
    /** Paths that stay reachable (auth + permission checks still apply to them). */
    public const EXCEPT = ['admin/platform/update/*', 'install', 'install/*', 'up'];

    /**
     * The admin sign-in page also stays reachable (App\Http\Middleware\PreventRequestsDuringMaintenance),
     * so an operator who lost the session mid-update can sign in again and resume the run.
     */
    public const LOGIN_PATH = 'admin/login';

    /** Livewire component names whose update requests are accepted during maintenance. */
    public const LOGIN_COMPONENTS = [\Filament\Auth\Pages\Login::class];

    /** Permissions whose holders receive the bypass cookie when they sign in during maintenance. */
    public const OPERATOR_PERMISSIONS = ['updates.install', 'backups.restore'];

    public function isDown(): bool
    {
        return app()->maintenanceMode()->active();
    }

    public function enable(int $retry = 120, ?string $secret = null): string
    {
        $secret ??= bin2hex(random_bytes(16));

        app()->maintenanceMode()->activate([
            'except' => self::EXCEPT,
            'redirect' => null,
            'retry' => $retry,
            'refresh' => null,
            'secret' => $secret,
            'status' => 503,
            'template' => null,
        ]);

        return $secret;
    }

    public function disable(): void
    {
        if ($this->isDown()) {
            app()->maintenanceMode()->deactivate();
        }
    }

    public function secret(): ?string
    {
        if (! $this->isDown()) {
            return null;
        }

        return app()->maintenanceMode()->data()['secret'] ?? null;
    }

    /**
     * Cookie that lets one browser through while maintenance is on (queued for the acting admin).
     */
    public function bypassCookie(string $secret): Cookie
    {
        return MaintenanceModeBypassCookie::create($secret);
    }
}
