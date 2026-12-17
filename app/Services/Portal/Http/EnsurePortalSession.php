<?php

namespace App\Services\Portal\Http;

use App\Services\Portal\PortalAuth;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Route middleware `portal.auth`: requires a valid portal session; exposes the customer as request attribute. */
class EnsurePortalSession
{
    public function __construct(protected PortalAuth $auth) {}

    public function handle(Request $request, Closure $next): Response
    {
        $customer = $this->auth->customer($request);

        if (! $customer) {
            return $request->expectsJson()
                ? response()->json(['message' => __('portal.session.expired')], 401)
                : redirect()->route('portal.login')->with('portal.notice', __('portal.session.expired'));
        }

        $request->attributes->set('portal_customer', $customer);
        view()->share('portalCustomer', $customer);

        return $next($request);
    }
}
