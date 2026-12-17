<?php

namespace App\Http\Controllers\Growth;

use App\Enums\EmailSendStatus;
use App\Models\EmailSend;
use App\Services\EmailMarketing\CampaignContentBuilder;
use App\Services\EmailMarketing\LinkTracker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

/**
 * Open pixel and click redirect. Both are bound to a send's tracking token.
 * The redirect only goes to a URL that (a) carries a valid HMAC for that token and (b) is one of the links of
 * that campaign as rendered for that recipient – it cannot be used as an open redirect.
 */
class TrackingController extends Controller
{
    /** 1×1 transparent GIF. */
    protected const PIXEL = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    public function open(string $token): Response
    {
        $send = $this->find($token);

        if ($send !== null && $send->opened_at === null && $send->sent_at !== null) {
            $send->opened_at = now();

            if ($send->status === EmailSendStatus::Sent) {
                $send->status = EmailSendStatus::Opened;
            }

            $send->save();
        }

        return response(base64_decode(self::PIXEL), 200, [
            'Content-Type' => 'image/gif',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
        ]);
    }

    public function click(Request $request, string $token, LinkTracker $links, CampaignContentBuilder $content): RedirectResponse
    {
        $send = $this->find($token);
        $url = LinkTracker::decode($request->query('u'));

        abort_if($send === null || $url === null, 404);
        abort_unless((bool) preg_match('#^https?://#i', $url) && ! preg_match('/[\r\n\s]/', $url), 404);
        abort_unless($links->isValid($send->tracking_token, $url, $request->query('s')), 404);

        $campaign = $send->campaign;
        $contact = $send->contact;

        abort_if($campaign === null || $contact === null, 404);
        abort_unless(in_array($url, $content->allowedLinks($campaign, $contact, $send), true), 404);

        if ($send->sent_at !== null) {
            $send->clicked_at ??= now();
            $send->opened_at ??= now();

            if (in_array($send->status, [EmailSendStatus::Sent, EmailSendStatus::Opened], true)) {
                $send->status = EmailSendStatus::Clicked;
            }

            $send->save();
        }

        return redirect()->away($url, 302, ['Referrer-Policy' => 'no-referrer']);
    }

    protected function find(string $token): ?EmailSend
    {
        if (! preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }

        return EmailSend::query()->where('tracking_token', $token)->first();
    }
}
