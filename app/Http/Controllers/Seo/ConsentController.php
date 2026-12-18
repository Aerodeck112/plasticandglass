<?php

namespace App\Http\Controllers\Seo;

use App\Http\Controllers\Controller;
use App\Services\Seo\Consent\ConsentLogger;
use App\Services\Seo\Tracking\TrackingConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * POST /pg/consent – proof-of-consent log for the cookie banner (throttled; no personal data accepted).
 */
class ConsentController extends Controller
{
    public function store(Request $request, ConsentLogger $logger, TrackingConfig $config): JsonResponse|RedirectResponse
    {
        // Without JavaScript the banner buttons submit a plain form: the decision is stored server-side.
        if (! $request->expectsJson() && ! $request->isJson()) {
            return $this->storeFromForm($request, $logger, $config);
        }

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

    /**
     * No-JS fallback: "accept all" / "reject all" posted as a normal form. Logs the proof of consent, sets the same
     * first-party cookie consent.js would write and returns the visitor to the page they were on (same host only).
     */
    protected function storeFromForm(Request $request, ConsentLogger $logger, TrackingConfig $config): RedirectResponse
    {
        $data = $request->validate([
            'version' => ['required', 'string', 'max:32'],
            'action' => ['required', Rule::in(['accept_all', 'reject_all'])],
        ]);

        $back = $this->sameHostReferer($request);

        // Outdated banner (policy changed meanwhile): store nothing, the fresh page asks again.
        if (! hash_equals($config->policyVersion(), (string) $data['version'])) {
            return redirect()->to($back);
        }

        $granted = $data['action'] === 'accept_all';
        $choices = ['preferences' => $granted, 'analytics' => $granted, 'marketing' => $granted];

        $logger->log($request, $choices, $data['action']);

        return redirect()->to($back)->withCookie(cookie(
            TrackingConfig::CONSENT_COOKIE,
            $config->consentCookieValue($choices),
            TrackingConfig::CONSENT_MAX_AGE_DAYS * 24 * 60,
            '/',
            null,
            $request->isSecure(),
            false, // readable by consent.js
            false,
            'lax',
        ));
    }

    /**
     * Path (+ query) of the referring page when it is on this host, otherwise the home page – never an external URL.
     */
    protected function sameHostReferer(Request $request): string
    {
        $referer = (string) $request->headers->get('referer', '');
        $parts = $referer !== '' ? parse_url($referer) : false;

        if (! is_array($parts) || ! isset($parts['host']) || ! hash_equals(strtolower($request->getHost()), strtolower($parts['host']))) {
            return '/';
        }

        $path = '/'.ltrim((string) ($parts['path'] ?? '/'), '/');

        return str_starts_with($path, '//') ? '/' : $path.(isset($parts['query']) ? '?'.$parts['query'] : '');
    }
}
