<?php

namespace App\Http\Middleware;

use App\Platform\Install\InstallState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the /install routes:
 *  - once storage/app/installed.lock exists every installer URL answers 404 (automatic lock);
 *  - before that, every step except the token form requires the one-time install token
 *    (storage/app/install-token.txt) to have been entered in this session.
 */
class InstallerAccess
{
    public const SESSION_KEY = 'platform_install_authorized';

    public function __construct(protected InstallState $state) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->state->isInstalled()) {
            abort(404);
        }

        // Make sure the token file exists as soon as the installer is first opened.
        $token = $this->state->token();

        if ($request->routeIs('install.token', 'install.token.verify')) {
            return $next($request);
        }

        $authorized = $request->session()->get(self::SESSION_KEY);

        if (! is_string($authorized) || ! hash_equals(hash('sha256', $token), $authorized)) {
            return redirect()->route('install.token');
        }

        return $next($request);
    }
}
