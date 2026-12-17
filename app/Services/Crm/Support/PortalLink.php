<?php

namespace App\Services\Crm\Support;

use Illuminate\Support\Facades\Route;

/**
 * Builds the customer-facing portal link for a plain portal token (the Portal module owns the route `portal.access`).
 */
class PortalLink
{
    public static function for(string $plainToken): string
    {
        return Route::has('portal.access')
            ? route('portal.access', ['token' => $plainToken])
            : url('/portal/'.$plainToken);
    }
}
