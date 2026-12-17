<?php

namespace App\Http\Controllers\Growth;

use App\Models\EmailContact;
use App\Services\EmailMarketing\EmailMarketingSettings;
use App\Services\EmailMarketing\SubscriptionManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Generic inbound webhook for external e-mail providers (bounces / complaints / unsubscribes).
 *
 * Authentication: header `X-Signature: sha256=<hex>` = HMAC-SHA256 of the raw request body with the shared secret
 * from settings (`email_marketing.webhook_secret`, stored encrypted). Without a configured secret the endpoint is off.
 *
 * Body: {"events": [{"type": "bounce"|"complaint"|"unsubscribe", "email": "...", "hard": true, "reason": "...", "message_id": "..."}]}
 */
class EmailEventWebhookController extends Controller
{
    public function __invoke(Request $request, EmailMarketingSettings $settings, SubscriptionManager $subscriptions): JsonResponse
    {
        $secret = $settings->webhookSecret();

        abort_if($secret === null, 404);

        $provided = preg_replace('/^sha256=/', '', (string) $request->header('X-Signature', ''));
        $expected = hash_hmac('sha256', $request->getContent(), $secret);

        abort_unless(is_string($provided) && hash_equals($expected, $provided), 401);

        $data = $request->validate([
            'events' => ['required', 'array', 'max:500'],
            'events.*.type' => ['required', 'string', 'in:bounce,complaint,unsubscribe'],
            'events.*.email' => ['required', 'email', 'max:255'],
            'events.*.hard' => ['sometimes', 'boolean'],
            'events.*.reason' => ['sometimes', 'nullable', 'string', 'max:500'],
            'events.*.message_id' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $processed = 0;

        foreach ($data['events'] as $event) {
            match ($event['type']) {
                'bounce' => $subscriptions->recordBounce($event['email'], (bool) ($event['hard'] ?? true), $event['reason'] ?? null, $event['message_id'] ?? null, 'webhook'),
                'complaint' => $subscriptions->recordComplaint($event['email'], 'webhook'),
                'unsubscribe' => ($contact = EmailContact::query()->where('email', mb_strtolower($event['email']))->first())
                    ? $subscriptions->unsubscribe($contact, 'webhook')
                    : $subscriptions->suppress($event['email'], 'unsubscribe', 'webhook'),
            };

            $processed++;
        }

        return response()->json(['processed' => $processed]);
    }
}
