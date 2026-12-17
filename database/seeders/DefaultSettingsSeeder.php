<?php

namespace Database\Seeders;

use App\Support\Settings;
use Illuminate\Database\Seeder;

/**
 * Registers the known setting keys with neutral defaults. Idempotent: existing rows are never overwritten.
 *
 * IMPORTANT: no company facts are invented here. Apart from the brand name and the website address,
 * every company value starts EMPTY and must be filled in by the company (installer / Setări).
 * The public site hides empty values.
 */
class DefaultSettingsSeeder extends Seeder
{
    /** group => [key => default] */
    public const DEFAULTS = [
        'company' => [
            'name' => 'Plastic and Glass',
            'website' => 'https://www.plasticandglass.ro',
            'legal_name' => null,
            'cui' => null,
            'reg_com' => null,
            'vat_rate' => null,        // default VAT % for quotes – set by the company, never hard-coded
            'phone' => null,
            'phone_alt' => null,
            'whatsapp' => null,
            'email' => null,
            'address' => null,
            'city' => null,
            'county' => null,
            'postal_code' => null,
            'schedule' => null,        // opening hours, structure defined by the Setări page
            'geo_lat' => null,
            'geo_lng' => null,
            'maps_url' => null,
            'bank_name' => null,
            'iban' => null,
            'facebook_url' => null,
            'instagram_url' => null,
            'youtube_url' => null,
            'tiktok_url' => null,
        ],
        'site' => [
            'logo_media_id' => null,
            'favicon_media_id' => null,
            'tagline' => null,
        ],
        'seo' => [
            'default_meta_title' => null,
            'default_meta_description' => null,
            'default_robots' => 'index,follow',
            'default_og_image_media_id' => null,
            'google_site_verification' => null,
        ],
        'mail' => [
            'from_name' => 'Plastic and Glass',
            'from_address' => null,
            'reply_to' => null,
            'notifications_to' => null, // internal recipient(s) for new lead / request alerts
            'smtp_host' => null,
            'smtp_port' => null,
            'smtp_username' => null,
            'smtp_encryption' => null,
        ],
        'ai' => [
            'enabled' => false,
            'provider' => null,
            'model' => null,
            'public_assistant_enabled' => false,
            'monthly_budget' => null,
        ],
        'analytics' => [
            'internal_enabled' => true,
            'ga4_measurement_id' => null,
            'gtm_id' => null,
            'meta_pixel_id' => null,
        ],
        'gdpr' => [
            'policy_version' => '1.0',
            'dpo_email' => null,
            'cookie_banner_enabled' => true,
        ],
        'b2b' => [
            'prospecting_enabled' => false,
            'daily_prospect_limit' => null,
        ],
        'backup' => [
            'schedule_enabled' => false,
            'keep_last' => 7,
        ],
        'security' => [
            'mfa_required' => false,
        ],
    ];

    /** Secrets: stored encrypted, start empty. */
    public const ENCRYPTED = [
        'mail.smtp_password',
        'ai.api_key',
        'backup.encryption_password',
    ];

    public function run(): void
    {
        $settings = app(Settings::class);

        foreach (self::DEFAULTS as $group => $values) {
            foreach ($values as $key => $default) {
                $settings->setDefault($group.'.'.$key, $default);
            }
        }

        foreach (self::ENCRYPTED as $key) {
            $settings->setDefault($key, null, encrypted: true);
        }
    }
}
