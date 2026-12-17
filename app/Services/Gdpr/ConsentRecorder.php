<?php

namespace App\Services\Gdpr;

use App\Enums\ConsentType;
use App\Models\ConsentLog;
use App\Support\Tokens;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Throwable;

/**
 * Append-only proof of consent / notice. Shared service for every module:
 *
 *   app(ConsentRecorder::class)->record(ConsentType::Marketing, true, $customer, $customer->email, 'form:contact');
 *
 * Stores the policy version in force (settings gdpr.policy_version, or the cookie / terms version for those types),
 * a keyed hash of the visitor IP and the user agent of the current request (when there is one).
 */
class ConsentRecorder
{
    public function record(ConsentType $type, bool $granted, ?Model $subject = null, ?string $email = null, string $source = 'unknown'): ConsentLog
    {
        $request = $this->request();

        return ConsentLog::query()->create([
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'email' => filled($email) ? Str::limit(mb_strtolower(trim((string) $email)), 255, '') : null,
            'type' => $type,
            'granted' => $granted,
            'policy_version' => $this->policyVersion($type),
            'ip_hash' => Tokens::fingerprint($request?->ip()),
            'user_agent' => $request ? Str::limit((string) $request->userAgent(), 497, '...') : null,
            'source' => Str::limit($source, 64, ''),
        ]);
    }

    /**
     * Latest decision recorded for an e-mail address and consent type (null = never asked).
     */
    public function latest(ConsentType $type, string $email): ?ConsentLog
    {
        return ConsentLog::query()
            ->where('type', $type->value)
            ->where('email', mb_strtolower(trim($email)))
            ->latest('id')
            ->first();
    }

    public function policyVersion(ConsentType $type): ?string
    {
        $version = match ($type) {
            ConsentType::CookiesAnalytics, ConsentType::CookiesMarketing, ConsentType::CookiesPreferences => settings('gdpr.cookie_policy_version') ?: settings('gdpr.policy_version'),
            ConsentType::Terms => settings('gdpr.terms_version') ?: settings('gdpr.policy_version'),
            default => settings('gdpr.policy_version'),
        };

        return filled($version) ? (string) $version : null;
    }

    protected function request(): ?\Illuminate\Http\Request
    {
        try {
            if (app()->runningInConsole() && ! app()->runningUnitTests()) {
                return null;
            }

            return request();
        } catch (Throwable) {
            return null;
        }
    }
}
