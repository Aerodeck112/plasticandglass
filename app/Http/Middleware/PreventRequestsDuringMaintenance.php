<?php

namespace App\Http\Middleware;

use App\Platform\Support\Maintenance;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance as Middleware;

/**
 * Maintenance gate with one addition to the framework's path list (Maintenance::EXCEPT): the admin
 * sign-in page keeps working, so an operator who lost the session in the middle of an update or
 * restore can authenticate again and resume the run. Only three kinds of request are let through:
 *
 *  - GET  admin/login
 *  - GET  the Livewire runtime script the login page loads
 *  - POST the Livewire update endpoint, and only when every component in the payload is the
 *         Filament login page (Livewire verifies the snapshot checksum afterwards, so the
 *         component name cannot be forged)
 *
 * Everything else still gets the 503 page; authentication, MFA, CSRF and the login rate limits
 * apply unchanged.
 */
class PreventRequestsDuringMaintenance extends Middleware
{
    /**
     * @param  \Illuminate\Http\Request  $request
     */
    protected function inExceptArray($request)
    {
        return parent::inExceptArray($request) || $this->isAdminLoginRequest($request);
    }

    /**
     * @param  \Illuminate\Http\Request  $request
     */
    protected function isAdminLoginRequest($request): bool
    {
        $path = trim($request->path(), '/');

        if ($request->isMethodSafe()) {
            return $path === Maintenance::LOGIN_PATH
                || preg_match('#^livewire(-[A-Za-z0-9]+)?/livewire(\.csp)?(\.min)?\.js$#', $path) === 1;
        }

        if (! $request->isMethod('POST') || preg_match('#^livewire(-[A-Za-z0-9]+)?/update$#', $path) !== 1) {
            return false;
        }

        $components = $request->input('components');

        if (! is_array($components) || $components === []) {
            return false;
        }

        foreach ($components as $component) {
            $snapshot = is_array($component) ? ($component['snapshot'] ?? null) : null;
            $snapshot = is_string($snapshot) ? json_decode($snapshot, true) : null;

            if (! is_array($snapshot) || ! in_array($snapshot['memo']['name'] ?? null, Maintenance::LOGIN_COMPONENTS, true)) {
                return false;
            }
        }

        return true;
    }
}
