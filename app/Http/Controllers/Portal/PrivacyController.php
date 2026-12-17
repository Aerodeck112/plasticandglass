<?php

namespace App\Http\Controllers\Portal;

use App\Enums\GdprRequestType;
use App\Models\GdprRequest;
use App\Services\Gdpr\GdprRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * GDPR self-service: registers an export or erasure request for the logged-in customer in the GDPR module
 * (same workflow as the public GDPR form: confirmation link by e-mail, then handled by staff).
 */
class PrivacyController extends PortalController
{
    public function index(Request $request): View
    {
        return view('portal.privacy', ['customer' => $this->customer($request)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $customer = $this->customer($request);
        $data = $request->validate(['type' => ['required', Rule::in(['export', 'erasure'])]], $this->messages());
        $back = redirect()->route('portal.privacy.index');
        $key = 'portal-gdpr:'.$customer->getKey();

        if (blank($customer->email)) {
            return $back->with('portal.notice', __('portal.privacy.no_email'));
        }

        if (RateLimiter::tooManyAttempts($key, 3)) {
            return $back->with('portal.notice', __('portal.privacy.throttled'));
        }

        RateLimiter::hit($key, 86400);

        $payload = [
            'type' => GdprRequestType::from($data['type']),
            'email' => $customer->email,
            'requester_name' => $customer->display_name,
            'details' => __('portal.privacy.request_details'),
        ];

        if (class_exists(GdprRequestService::class)) {
            $service = app(GdprRequestService::class);
            $gdpr = $service->create($payload);
            $service->sendVerification($gdpr);
        } else {
            $gdpr = GdprRequest::query()->create($payload + ['customer_id' => $customer->getKey()]);
        }

        audit('portal.gdpr_requested', $customer, ['type' => $data['type'], 'reference' => $gdpr->reference]);

        return $back->with('portal.success', __('portal.privacy.registered', ['reference' => $gdpr->reference]));
    }
}
