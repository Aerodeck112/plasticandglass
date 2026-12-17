<?php

namespace App\Http\Controllers\Seo;

use App\Http\Controllers\Controller;
use App\Services\Seo\Consent\ConsentLogger;
use App\Services\Seo\Tracking\TrackingConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * POST /pg/consent – proof-of-consent log for the cookie banner (throttled; no personal data accepted).
 */
class ConsentController extends Controller
{
    public function store(Request $request, ConsentLogger $logger, TrackingConfig $config): JsonResponse
    {
        $data = $request->validate([
            'version' => ['required', 'string', 'max:32'],
            'action' => ['required', Rule::in(ConsentLogger::ACTIONS)],
            'choices' => ['required', 'array:preferences,analytics,marketing'],
            'choices.preferences' => ['required', 'boolean'],
            'choices.analytics' => ['required', 'boolean'],
            'choices.marketing' => ['required', 'boolean'],
        ]);

        $current = $config->policyVersion();

        // The visitor answered an outdated banner: nothing is recorded, the client must ask again.
        if (! hash_equals($current, (string) $data['version'])) {
            return response()->json(['status' => 'outdated', 'policyVersion' => $current], 409);
        }

        $logger->log($request, array_map(fn ($value): bool => filter_var($value, FILTER_VALIDATE_BOOLEAN), $data['choices']), $data['action']);

        return response()->json(['status' => 'recorded', 'policyVersion' => $current], 201);
    }
}
