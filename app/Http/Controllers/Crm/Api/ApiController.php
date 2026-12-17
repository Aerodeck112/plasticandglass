<?php

namespace App\Http\Controllers\Crm\Api;

use App\Http\Controllers\Controller;
use App\Services\Crm\Api\ApiToken;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

/**
 * Base of the REST API v1 controllers. Each endpoint calls ability(): the user must hold the permission
 * (same names as the back office) AND the token must be allowed to use it.
 */
abstract class ApiController extends Controller
{
    protected function ability(Request $request, string $permission): void
    {
        $token = $request->attributes->get('crm_api_token');
        $user = $request->user();

        if (! $user || ! $token instanceof ApiToken || ! $user->can($permission) || ! $token->allows($permission)) {
            throw new HttpResponseException(response()->json([
                'message' => __('crm.api.forbidden'),
                'required_permission' => $permission,
            ], 403));
        }
    }

    protected function perPage(Request $request): int
    {
        return min(100, max(1, (int) $request->integer('per_page', 25)));
    }

    protected function like(string $term): string
    {
        return '%'.str_replace(['%', '_'], ['\%', '\_'], trim($term)).'%';
    }
}
