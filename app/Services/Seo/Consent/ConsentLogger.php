<?php

namespace App\Services\Seo\Consent;

use App\Enums\ConsentType;
use App\Models\ConsentLog;
use App\Services\Gdpr\ConsentRecorder;
use App\Services\Seo\Tracking\TrackingConfig;
use App\Support\Tokens;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Server-side proof of a cookie-banner decision: one append-only `consent_logs` row per optional category
 * (preferences, analytics, marketing) with the policy version, a keyed hash of the IP (never the IP) and the user agent.
 */
class ConsentLogger
{
    public const CATEGORIES = [
        'preferences' => ConsentType::CookiesPreferences,
        'analytics' => ConsentType::CookiesAnalytics,
        'marketing' => ConsentType::CookiesMarketing,
    ];

    public const ACTIONS = ['accept_all', 'reject_all', 'custom'];

    public function __construct(protected TrackingConfig $config) {}

    /**
     * @param  array<string, bool>  $choices
     * @return array<int, ConsentLog>
     */
    public function log(Request $request, array $choices, string $action): array
    {
        $source = 'cookie-banner:'.(in_array($action, self::ACTIONS, true) ? $action : 'custom');
        $logs = [];

        foreach (self::CATEGORIES as $category => $type) {
            $granted = (bool) ($choices[$category] ?? false);

            if (class_exists(ConsentRecorder::class)) {
                $logs[] = app(ConsentRecorder::class)->record($type, $granted, null, null, $source);

                continue;
            }

            $logs[] = ConsentLog::query()->create([
                'type' => $type,
                'granted' => $granted,
                'policy_version' => $this->config->policyVersion(),
                'ip_hash' => Tokens::fingerprint($request->ip()),
                'user_agent' => Str::limit((string) $request->userAgent(), 497, '...'),
                'source' => $source,
            ]);
        }

        return $logs;
    }
}
