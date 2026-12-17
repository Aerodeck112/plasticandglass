<?php

namespace App\Http\Controllers\Gdpr;

use App\Enums\GdprRequestType;
use App\Http\Controllers\Controller;
use App\Services\Analytics\EventRecorder;
use App\Services\Gdpr\GdprRequestService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Public GDPR request endpoint.
 *
 *  GET  /gdpr/cerere                      – minimal standalone page with the form (the Site team may instead
 *                                           `@include('filament.system.gdpr.public-form')` inside its own layout)
 *  POST /gdpr/cerere                      – stores the request and e-mails a verification link
 *  GET  /gdpr/verificare/{reference}/{token} – confirms the request (→ in_progress, handlers notified)
 *
 * Anti-abuse: honeypot field, throttle (see SystemServiceProvider), and the response is the
 * same whether or not the address is known (no account enumeration).
 */
class GdprRequestController extends Controller
{
    public const HONEYPOT = 'website';

    public function show(): View
    {
        return view('filament.system.gdpr.public-page', ['status' => session('gdpr_status')]);
    }

    public function store(Request $request, GdprRequestService $service): JsonResponse|RedirectResponse
    {
        // Bots that fill the hidden field get the normal success answer and nothing is stored.
        if (filled($request->input(self::HONEYPOT))) {
            return $this->success($request);
        }

        $validator = Validator::make($request->all(), [
            'type' => ['required', Rule::in(GdprRequestType::values())],
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'details' => ['nullable', 'string', 'max:5000'],
            'confirm' => ['accepted'],
        ], [], [
            'type' => mb_strtolower((string) __('system.gdpr.public.fields.type')),
            'name' => mb_strtolower((string) __('system.gdpr.public.fields.name')),
            'email' => mb_strtolower((string) __('system.gdpr.public.fields.email')),
            'details' => mb_strtolower((string) __('system.gdpr.public.fields.details')),
            'confirm' => mb_strtolower((string) __('system.gdpr.public.fields.confirm')),
        ]);

        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => __('system.gdpr.public.invalid'), 'errors' => $validator->errors()], 422);
            }

            return back()->withErrors($validator, 'gdpr')->withInput($request->except(self::HONEYPOT));
        }

        $data = $validator->validated();

        $gdprRequest = $service->create([
            'type' => $data['type'],
            'email' => $data['email'],
            'requester_name' => $data['name'],
            'details' => $data['details'] ?? null,
        ]);

        $service->sendVerification($gdprRequest);

        audit('gdpr.request_received', $gdprRequest, ['channel' => 'public_form']);
        app(EventRecorder::class)->record('gdpr_request_submitted', ['type' => $gdprRequest->type->value]);

        return $this->success($request);
    }

    public function verify(string $reference, string $token, GdprRequestService $service): View
    {
        $gdprRequest = $service->verify($reference, $token);

        return view('filament.system.gdpr.public-page', [
            'status' => $gdprRequest ? 'verified' : 'invalid',
            'reference' => $gdprRequest?->reference,
            'hideForm' => true,
        ]);
    }

    protected function success(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => __('system.gdpr.public.sent')]);
        }

        return redirect()->to(url()->previous(route('gdpr.request')).'#gdpr-cerere')->with('gdpr_status', 'sent');
    }
}
