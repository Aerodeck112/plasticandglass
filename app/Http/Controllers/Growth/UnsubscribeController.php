<?php

namespace App\Http\Controllers\Growth;

use App\Models\EmailContact;
use App\Models\EmailSend;
use App\Services\EmailMarketing\SubscriptionManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

/**
 * Public unsubscribe flow (no login):
 *  - GET  /dezabonare/{token}            confirmation page (a GET never changes anything – mail scanners prefetch links)
 *  - POST /dezabonare/{token}            confirm from the page (CSRF protected)
 *  - POST /dezabonare/{token}/one-click  RFC 8058 one-click (List-Unsubscribe-Post), CSRF-exempt but token-bound
 */
class UnsubscribeController extends Controller
{
    public function __construct(protected SubscriptionManager $subscriptions) {}

    public function show(string $token): View
    {
        $contact = $this->contact($token);

        return view('growth.unsubscribe', [
            'contact' => $contact,
            'maskedEmail' => self::mask($contact->email),
            'done' => false,
            'action' => route('growth.unsubscribe.confirm', array_filter(['token' => $token, 'c' => request()->query('c')])),
        ]);
    }

    public function confirm(Request $request, string $token): View
    {
        $contact = $this->contact($token);
        $this->subscriptions->unsubscribe($contact, 'link', $this->send($request, $contact));

        return view('growth.unsubscribe', ['contact' => $contact, 'maskedEmail' => self::mask($contact->email), 'done' => true, 'action' => null]);
    }

    public function oneClick(Request $request, string $token): Response
    {
        $contact = $this->contact($token);
        $this->subscriptions->unsubscribe($contact, 'one-click', $this->send($request, $contact));

        return response('OK', 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    protected function contact(string $token): EmailContact
    {
        abort_unless((bool) preg_match('/^[a-f0-9]{64}$/', $token), 404);

        return EmailContact::query()->where('unsubscribe_token', $token)->firstOrFail();
    }

    protected function send(Request $request, EmailContact $contact): ?EmailSend
    {
        $tracking = (string) $request->query('c', '');

        if (! preg_match('/^[a-f0-9]{64}$/', $tracking)) {
            return null;
        }

        return EmailSend::query()->where('tracking_token', $tracking)->where('contact_id', $contact->id)->first();
    }

    public static function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 2).str_repeat('•', max(1, mb_strlen($local) - 2)).'@'.$domain;
    }
}
