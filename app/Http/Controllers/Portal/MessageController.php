<?php

namespace App\Http\Controllers\Portal;

use App\Services\Portal\PortalMessenger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class MessageController extends PortalController
{
    public function index(Request $request, PortalMessenger $messenger): View
    {
        $customer = $this->customer($request);

        return view('portal.messages', [
            'messages' => $messenger->thread($customer),
            'leads' => $customer->leads()->with('formSubmissions')->latest('id')->limit(30)->get(),
        ]);
    }

    public function store(Request $request, PortalMessenger $messenger): RedirectResponse
    {
        $customer = $this->customer($request);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:3000'],
            'lead' => ['nullable', 'integer'],
        ], $this->messages(), ['body' => __('portal.messages.body_label')]);

        $key = 'portal-message:'.$customer->getKey();

        if (RateLimiter::tooManyAttempts($key, 20)) {
            return redirect()->route('portal.messages.index')->withInput()->withErrors(['body' => __('portal.messages.throttled')]);
        }

        RateLimiter::hit($key, 3600);

        // The related request must be the customer's own; anything else is ignored (never trusted).
        $lead = filled($data['lead'] ?? null) ? $customer->leads()->whereKey((int) $data['lead'])->first() : null;

        $messenger->receiveFromCustomer($customer, $data['body'], $lead ?: $customer);

        return redirect()->route('portal.messages.index')->with('portal.success', __('portal.messages.sent'));
    }
}
