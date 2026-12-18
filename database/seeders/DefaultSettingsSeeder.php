<?php

namespace Database\Seeders;

use App\Services\EmailMarketing\EmailMarketingSettings;
use App\Services\Prospecting\ProspectingSettings;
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
            'bing_site_verification' => null,
            'facebook_domain_verification' => null,
            'title_suffix' => null,            // empty = " | <brand>"
            'area_served' => null,
            'aggregate_rating_enabled' => false, // rating markup only after the admin switches it on (verified reviews)
            'discourage_indexing' => false,      // staging switch: noindex everywhere
            'llms_txt_enabled' => true,
            'robots_extra_disallow' => [],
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
            'google_ads_id' => null,
            'google_ads_conversion_labels' => [],
            'advanced_consent_mode' => false,
            'meta_capi_enabled' => false,
            'meta_capi_test_code' => null,
        ],
        'gdpr' => [
            'policy_version' => '1.0',
            'dpo_email' => null,
            'cookie_banner_enabled' => true,
            'cookie_policy_version' => null,   // empty = policy_version
            'terms_version' => null,
            'processing_notice' => null,
            // Automatic deletion stays OFF until the owner reviews the periods (Sistem → Setări → GDPR). The
            // gdpr.retention_<rule>_months keys are deliberately NOT registered: a stored empty value means "keep forever".
            'retention_enabled' => false,
        ],
        // Public forms (Forms module) – same values the code falls back to.
        'forms' => [
            'spam_threshold' => 60,
            'min_fill_seconds' => 3,
            'block_duplicate_plate' => true,
            'duplicate_window_days' => 30,
            'ocr_enabled' => true,
            'captcha_provider' => null,
            'consent_note' => null,
        ],
        // Client portal.
        'portal' => [
            'session_minutes' => 30,
            'stage_labels' => null,
        ],
        // b2b.* and email_marketing.* (Growth module) are registered in run() from the module's own DEFAULTS
        // constants (ProspectingSettings / EmailMarketingSettings), so the two can never drift apart.
        'b2b' => [
            'prospecting_enabled' => false,
            'daily_prospect_limit' => null,
        ],
        'email_marketing' => [
            'imap_host' => null,
            'imap_port' => 993,
            'imap_username' => null,
            'imap_folder' => 'INBOX',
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
        'email_marketing.webhook_secret',
        'email_marketing.imap_password',
        'analytics.meta_capi_token',
    ];

    /**
     * DEFAULTS plus the Growth module's own defaults (prospecting limits, e-mail throttles).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function defaults(): array
    {
        $defaults = self::DEFAULTS;

        if (class_exists(ProspectingSettings::class)) {
            $defaults['b2b'] = ProspectingSettings::DEFAULTS + $defaults['b2b'];
        }

        if (class_exists(EmailMarketingSettings::class)) {
            $defaults['email_marketing'] = EmailMarketingSettings::DEFAULTS + $defaults['email_marketing'];
        }

        return $defaults;
    }

    public function run(): void
    {
        $settings = app(Settings::class);

        // Start from what the database really holds: within `migrate:fresh --seed` the Settings singleton may still
        // remember the rows of the database that was just dropped, and "existing" keys would then never be created.
        $settings->flush();

        foreach (self::defaults() as $group => $values) {
            foreach ($values as $key => $default) {
                $settings->setDefault($group.'.'.$key, $default);
            }
        }

        foreach (self::ENCRYPTED as $key) {
            $settings->setDefault($key, null, encrypted: true);
        }
    }
}
