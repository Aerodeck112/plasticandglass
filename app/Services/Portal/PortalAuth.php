<?php

namespace App\Services\Portal;

use App\Models\Customer;
use App\Models\PortalToken;
use Illuminate\Http\Request;

/**
 * Password-less portal session. A customer opens /portal/acces/{token}; the token (stored only as a sha256 hash)
 * is exchanged for a session bound to that customer and the browser is redirected to clean URLs, so the token
 * never appears in later URLs or referrers. The session is re-validated on every request: the token must still be
 * valid (not revoked / expired), the customer active and not anonymised, and the session not idle for longer than
 * settings('portal.session_minutes', 30).
 */
class PortalAuth
{
    public const SESSION_KEY = 'portal';

    public function attempt(Request $request, ?string $plain): ?Customer
    {
        if (! is_string($plain) || ! preg_match('/^[A-Za-z0-9]{32,128}$/', $plain)) {
            return null;
        }

        $token = PortalToken::findValid($plain, 'portal_access');
        $customer = $token?->customer;

        if (! $token || ! $this->customerAllowed($customer)) {
            return null;
        }

        $token->markUsed();

        // New session id (session fixation) and no leftovers from a previous portal user on this browser.
        $request->session()->forget(self::SESSION_KEY);
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, [
            'customer_id' => $customer->getKey(),
            'token_id' => $token->getKey(),
            'started_at' => now()->getTimestamp(),
            'last_activity' => now()->getTimestamp(),
        ]);

        audit('portal.login', $customer, ['token_id' => $token->getKey()]);

        return $customer;
    }

    public function customer(Request $request): ?Customer
    {
        $state = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;

        if (! is_array($state) || empty($state['customer_id']) || empty($state['token_id'])) {
            return null;
        }

        if (now()->getTimestamp() - (int) ($state['last_activity'] ?? 0) > $this->idleMinutes() * 60) {
            $this->logout($request);

            return null;
        }

        $token = PortalToken::query()->whereKey($state['token_id'])->where('customer_id', $state['customer_id'])->first();
        $customer = $token?->isValid() ? $token->customer : null;

        if (! $this->customerAllowed($customer)) {
            $this->logout($request);

            return null;
        }

        $request->session()->put(self::SESSION_KEY.'.last_activity', now()->getTimestamp());

        return $customer;
    }

    public function logout(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(self::SESSION_KEY);
            $request->session()->regenerate();
        }
    }

    public function idleMinutes(): int
    {
        return min(240, max(5, (int) settings('portal.session_minutes', 30)));
    }

    protected function customerAllowed(?Customer $customer): bool
    {
        return $customer !== null && $customer->is_active && ! $customer->isAnonymized() && ! $customer->trashed();
    }
}
