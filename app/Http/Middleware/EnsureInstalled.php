<?php

namespace App\Http\Middleware;

use App\Platform\Install\InstallState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Until storage/app/installed.lock exists every request is sent to the web installer.
 * (Once it exists, the /install routes themselves answer 404 – see routes/install.php.)
 */
class EnsureInstalled
{
    public function __construct(protected InstallState $state) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->state->enforced() || $this->state->isInstalled()) {
            return $next($request);
        }

        if ($request->is('install', 'install/*')) {
            // The wizard must work before any table exists: file based session + cache.
            config(['session.driver' => 'file', 'cache.default' => 'file']);

            return $next($request);
        }

        if ($request->is('up')) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('platform.install.not_installed')], 503);
        }

        return redirect('/install');
    }
}
