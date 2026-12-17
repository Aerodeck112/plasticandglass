<?php

namespace App\Services\Portal;

use App\Mail\Portal\PortalAccessLinkMail;
use App\Models\Customer;
use App\Models\PortalToken;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/**
 * "Trimite-mi un link de acces": issues a temporary portal token and e-mails the link – only ever to the address
 * stored on the customer record. The caller always shows the same neutral answer, so the form cannot be used to
 * find out whether an e-mail address belongs to a customer.
 */
class PortalAccessLinks
{
    public const LINK_TTL_HOURS = 48;

    public const MAX_PER_ADDRESS_PER_HOUR = 3;

    /** Returns nothing on purpose: the outcome must not be observable. */
    public function requestByEmail(string $email): void
    {
        $email = mb_strtolower(trim($email));
        $key = 'portal-link-address:'.sha1($email);

        if (RateLimiter::tooManyAttempts($key, self::MAX_PER_ADDRESS_PER_HOUR)) {
            return;
        }

        RateLimiter::hit($key, 3600);

        $customer = Customer::query()
            ->whereNull('anonymized_at')
            ->where('is_active', true)
            ->where('email', $email)
            ->orderBy('id')
            ->first();

        if (! $customer) {
            return;
        }

        try {
            Mail::mailer('transactional')->to($customer->email)->queue(new PortalAccessLinkMail($this->linkFor($customer, self::LINK_TTL_HOURS)));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Fresh single-purpose access link for a customer (the plain token exists only inside the returned URL). */
    public function linkFor(Customer $customer, ?int $ttlHours = null, ?Model $subject = null): string
    {
        [, $plain] = PortalToken::issue($customer, 'portal_access', $ttlHours ? now()->addHours($ttlHours) : null, $subject);

        return route('portal.access', ['token' => $plain]);
    }
}
