<?php

namespace App\Services\EmailMarketing;

/**
 * Typed access to the `email_marketing.*` runtime settings (throttles suited to shared-hosting SMTP limits).
 */
class EmailMarketingSettings
{
    public const DEFAULTS = [
        'per_minute' => 10,
        'per_hour' => 100,
        'batch_size' => 10,
        'track_opens' => true,
        'track_clicks' => true,
        'soft_bounce_threshold' => 3,
        'four_eyes' => false,
    ];

    public const WEBHOOK_SECRET = 'email_marketing.webhook_secret';

    public function get(string $key): mixed
    {
        return settings('email_marketing.'.$key, self::DEFAULTS[$key] ?? null);
    }

    public function int(string $key, int $min = 0, int $max = 100000): int
    {
        $value = $this->get($key);

        return max($min, min($max, is_numeric($value) ? (int) $value : (int) (self::DEFAULTS[$key] ?? 0)));
    }

    public function bool(string $key): bool
    {
        return (bool) $this->get($key);
    }

    public function webhookSecret(): ?string
    {
        $secret = settings(self::WEBHOOK_SECRET);

        return is_string($secret) && strlen($secret) >= 16 ? $secret : null;
    }

    public function fromAddress(?string $campaignFrom = null): ?string
    {
        $address = $campaignFrom ?: (settings('mail.marketing_from_address') ?: settings('mail.from_address'));

        return filter_var((string) $address, FILTER_VALIDATE_EMAIL) ? (string) $address : null;
    }

    public function fromName(?string $campaignName = null): string
    {
        return (string) ($campaignName ?: (settings('mail.marketing_from_name') ?: settings('mail.from_name') ?: settings('company.name', config('app.name'))));
    }

    /**
     * Physical sender identity shown in every marketing e-mail footer (from Setări → Companie; never invented).
     *
     * @return array{name: ?string, legal_name: ?string, address: ?string, cui: ?string, phone: ?string, email: ?string, website: ?string}
     */
    public function senderIdentity(): array
    {
        $address = implode(', ', array_filter([
            settings('company.address'), settings('company.city'), settings('company.county'), settings('company.postal_code'),
        ], fn ($v) => filled($v)));

        return [
            'name' => settings('company.name'),
            'legal_name' => settings('company.legal_name'),
            'address' => filled(settings('company.address')) ? $address : null,
            'cui' => settings('company.cui'),
            'phone' => settings('company.phone'),
            'email' => settings('company.email'),
            'website' => settings('company.website'),
        ];
    }
}
