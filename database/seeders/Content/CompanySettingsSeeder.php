<?php

namespace Database\Seeders\Content;

use App\Support\Settings;
use Illuminate\Database\Seeder;

/**
 * Owner-confirmed company identity and the SEO / tracking / GDPR setting defaults.
 *
 * Values are written only while the setting is still empty, so nothing an administrator saved is overwritten.
 * Still unknown (left empty, hidden by the UI): opening hours, postal code, WhatsApp number, geo coordinates.
 */
class CompanySettingsSeeder extends Seeder
{
    /** Confirmed by the owner (December 2026). */
    public const COMPANY = [
        'company.legal_name' => 'PLASTIC AND GLASS ROMANIA SRL',
        'company.cui' => '15035074',
        'company.reg_com' => 'J2002000981264',
        'company.euid' => 'ROONRC.J2002000981264',
        'company.founded_on' => '2002-11-22',
        'company.phone' => '+40 724 222 024',
        'company.email' => 'plasticandglass@yahoo.com',
        'company.address' => 'Strada Livezeni 2',
        'company.city' => 'Târgu Mureș',
        'company.county' => 'Mureș',
        'company.country' => 'RO',
        'company.facebook_url' => 'https://www.facebook.com/plasticandglass.ro',
        'site.tagline' => 'Tinichigerie, vopsitorie și parbrize în Târgu Mureș, din 2002',
        'seo.default_meta_title' => 'Service auto Târgu Mureș, din 2002 | Plastic and Glass',
        'seo.default_meta_description' => 'Atelier auto în Târgu Mureș, din 2002: tinichigerie, vopsitorie, reparații bare și parbrize, mecanică, diagnosticare și reparații prin asigurare.',
        'gdpr.processing_notice' => 'Datele trimise prin acest formular sunt prelucrate de PLASTIC AND GLASS ROMANIA SRL pentru a răspunde solicitării tale și pentru a întocmi oferta sau programarea cerută. Fotografiile și documentele încărcate sunt văzute doar de personalul autorizat. Detalii despre prelucrare și despre drepturile tale găsești în Politica de confidențialitate.',
    ];

    /** Created only when the key does not exist yet. */
    public const DEFAULTS = [
        'company.unconfirmed_fields' => ['schedule', 'postal_code', 'whatsapp', 'geo_lat', 'geo_lng'],
        'company.maps_embed_url' => null,
        'company.google_reviews_url' => null,
        'seo.title_suffix' => ' | Plastic and Glass',
        'seo.discourage_indexing' => false,
        'seo.llms_txt_enabled' => true,
        'seo.aggregate_rating_enabled' => false,
        'seo.area_served' => null,
        'seo.bing_site_verification' => null,
        'seo.facebook_domain_verification' => null,
        'seo.robots_extra_disallow' => null,
        'analytics.google_ads_id' => null,
        'analytics.google_ads_conversion_labels' => null,
        'analytics.advanced_consent_mode' => false,
        'analytics.meta_capi_enabled' => false,
        'analytics.meta_capi_test_code' => null,
        'gdpr.cookie_policy_version' => '1.0',
    ];

    public const ENCRYPTED = ['analytics.meta_capi_token'];

    public function run(): void
    {
        $settings = app(Settings::class);

        foreach (self::COMPANY as $key => $value) {
            if ($settings->get($key) === null) {
                $settings->set($key, $value);
            }
        }

        foreach (self::DEFAULTS as $key => $value) {
            $settings->setDefault($key, $value);
        }

        foreach (self::ENCRYPTED as $key) {
            $settings->setDefault($key, null, encrypted: true);
        }
    }
}
