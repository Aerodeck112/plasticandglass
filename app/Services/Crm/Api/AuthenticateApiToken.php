<?php

namespace App\Services\Crm\Api;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bearer token authentication for /api/v1 (hashed personal tokens, see ApiToken). The authenticated user must be
 * active and allowed to use the back office; every endpoint then checks the same permissions as the panel.
 */
class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = ApiToken::findValid($request->bearerToken());
        $user = $token?->user;

        if (! $token || ! $user || ! $user->is_active || ! $user->can('admin.access')) {
            return response()->json(['message' => __('crm.api.unauthenticated')], 401);
        }

        // Throttle the bookkeeping write to once per minute.
        if ($token->last_used_at === null || $token->last_used_at->lt(now()->subMinute())) {
            $token->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);
        $request->attributes->set('crm_api_token', $token);

        return $next($request);
    }
}
