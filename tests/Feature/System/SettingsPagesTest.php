<?php

namespace Tests\Feature\System;

use App\Filament\Pages\System\Settings\CompanySettings;
use App\Filament\Pages\System\Settings\CrmSettings;
use App\Filament\Pages\System\Settings\GdprSettings;
use App\Filament\Pages\System\Settings\MailSettings;
use App\Filament\Pages\System\Settings\NotificationSettings;
use App\Filament\Pages\System\Settings\SecuritySettings;
use App\Filament\Pages\System\Settings\SettingsPage;
use App\Filament\Pages\System\Settings\SiteSettings;
use App\Filament\Pages\System\Settings\TrackingSettings;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\System\NotificationRouter;
use App\Support\Settings;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;

class SettingsPagesTest extends SystemTestCase
{
    public static function pages(): array
    {
        return array_map(fn (string $page): array => [$page], array_combine(
            array_map('class_basename', SettingsPage::PAGES),
            SettingsPage::PAGES,
        ));
    }

    #[DataProvider('pages')]
    public function test_page_renders_for_settings_manager_and_untouched_save_is_valid(string $page): void
    {
        $this->actingAs($this->admin);

        Livewire::test($page)
            ->assertOk()
            ->call('save')
            ->assertHasNoErrors();

        $this->get($page::getUrl())->assertOk();
    }

    #[DataProvider('pages')]
    public function test_page_is_forbidden_without_settings_manage(string $page): void
    {
        $this->actingAs($this->limited);

        $this->assertFalse($page::canAccess());
        Livewire::test($page)->assertForbidden();
        $this->get($page::getUrl())->assertForbidden();
    }

    public function test_company_settings_are_saved_including_euid_and_founding_date(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CompanySettings::class)
            ->set('data.name', 'Firma Test')
            ->set('data.cui', 'RO123')
            ->set('data.euid', 'ROONRC.J00000000000')
            ->set('data.country', 'ro')
            ->set('data.google_reviews_url', 'https://g.page/r/exemplu/review')
            ->set('data.founded_on', '2001-02-03')
            ->set('data.phone', '0700 000 000')
            ->set('data.schedule.monday.open', '08:00')
            ->set('data.schedule.monday.close', '17:00')
            ->set('data.schedule.sunday.closed', true)
            ->call('save')
            ->assertHasNoErrors();

        $settings = app(Settings::class);
        $this->assertSame('Firma Test', $settings->get('company.name'));
        $this->assertSame('ROONRC.J00000000000', $settings->get('company.euid'));
        $this->assertSame('2001-02-03', $settings->get('company.founded_on'));
        $this->assertSame('RO', $settings->get('company.country'));
        $this->assertSame('https://g.page/r/exemplu/review', $settings->get('company.google_reviews_url'));
        $this->assertSame('0700 000 000', $settings->get('company.phone'));

        $schedule = $settings->get('company.schedule');
        $this->assertSame('08:00', $schedule['monday']['open']);
        $this->assertSame('17:00', $schedule['monday']['close']);
        $this->assertSame('Luni', $schedule['monday']['label']);
        $this->assertTrue((bool) $schedule['sunday']['closed']);

        $log = AuditLog::query()->where('action', 'settings.updated')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('company', $log->meta['group']);
        $this->assertContains('name', $log->meta['changed']);
    }

    public function test_company_settings_validate_email_iban_and_schedule(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CompanySettings::class)
            ->set('data.email', 'nu-este-email')
            ->set('data.iban', 'RO00XXXX')
            ->set('data.schedule.monday.open', '18:00')
            ->set('data.schedule.monday.close', '09:00')
            ->call('save')
            ->assertHasErrors(['data.email', 'data.iban', 'data.schedule.monday.close']);

        $this->assertNull(app(Settings::class)->get('company.email'));
    }

    public function test_validation_messages_are_romanian(): void
    {
        $this->actingAs($this->admin);

        $component = Livewire::test(CompanySettings::class)->set('data.email', 'nu-este-email')->call('save');

        $message = $component->errors()->first('data.email');
        $this->assertStringContainsString('adresă de e-mail validă', $message);
    }

    public function test_site_settings_save_and_reject_unsafe_cta_url(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(SiteSettings::class)
            ->set('data.tagline', 'Un slogan')
            ->set('data.header_cta_label', 'Cere ofertă')
            ->set('data.header_cta_url', 'javascript:alert(1)')
            ->call('save')
            ->assertHasErrors(['data.header_cta_url']);

        Livewire::test(SiteSettings::class)
            ->set('data.tagline', 'Un slogan')
            ->set('data.header_cta_label', 'Cere ofertă')
            ->set('data.header_cta_url', '/contact')
            ->set('data.brand_color', '#112233')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Un slogan', settings('site.tagline'));
        $this->assertSame('/contact', settings('site.header_cta_url'));
    }

    public function test_tracking_ids_are_format_validated(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(TrackingSettings::class)
            ->set('data.ga4_measurement_id', 'UA-123')
            ->set('data.gtm_id', 'XYZ')
            ->set('data.meta_pixel_id', 'abc')
            ->call('save')
            ->assertHasErrors(['data.ga4_measurement_id', 'data.gtm_id', 'data.meta_pixel_id']);

        Livewire::test(TrackingSettings::class)
            ->set('data.ga4_measurement_id', 'G-ABC123DEF4')
            ->set('data.gtm_id', 'GTM-ABC1234')
            ->set('data.meta_pixel_id', '123456789012345')
            ->set('data.google_ads_id', 'AW-123456789')
            ->set('data.google_ads_conversion_labels', ['generate_lead' => 'AbCdEfGh'])
            ->set('data.advanced_consent_mode', true)
            ->set('data.meta_capi_enabled', true)
            ->set('data.meta_capi_test_code', 'TEST12345')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(['generate_lead' => 'AbCdEfGh'], settings('analytics.google_ads_conversion_labels'));
        $this->assertSame(['generate_lead' => 'AbCdEfGh'], app(\App\Services\Seo\Tracking\TrackingConfig::class)->adsConversionLabels());
        $this->assertTrue(settings('analytics.advanced_consent_mode'));
        $this->assertTrue(settings('analytics.meta_capi_enabled'));
        $this->assertSame('TEST12345', settings('analytics.meta_capi_test_code'));

        Livewire::test(TrackingSettings::class)
            ->set('data.google_ads_conversion_labels', ['eveniment_inventat' => 'AbCdEfGh'])
            ->call('save')
            ->assertHasErrors(['data.google_ads_conversion_labels']);

        $this->assertSame('G-ABC123DEF4', settings('analytics.ga4_measurement_id'));
        $this->assertSame('GTM-ABC1234', settings('analytics.gtm_id'));
    }

    public function test_meta_capi_token_is_encrypted_and_never_rendered(): void
    {
        $this->actingAs($this->admin);
        $secret = 'EAAB-capi-token-9f3k2jd8';

        Livewire::test(TrackingSettings::class)
            ->set('data.meta_capi_token', $secret)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('data.meta_capi_token', null)
            ->assertDontSee($secret);

        $row = Setting::query()->where('group', 'analytics')->where('key', 'meta_capi_token')->first();
        $this->assertNotNull($row);
        $this->assertTrue((bool) $row->is_encrypted);
        $this->assertStringNotContainsString($secret, (string) $row->getRawOriginal('value'));
        $this->assertSame($secret, app(Settings::class)->get('analytics.meta_capi_token'));

        $fresh = Livewire::test(TrackingSettings::class);
        $fresh->assertDontSee($secret)->assertSee(__('system.settings.secret_stored'));
        $this->assertStringNotContainsString($secret, json_encode($fresh->snapshot));
        $this->get(TrackingSettings::getUrl())->assertOk()->assertDontSee($secret);
    }

    public function test_smtp_password_is_write_only_kept_when_blank_and_clearable(): void
    {
        $this->actingAs($this->admin);
        $secret = 'Sm7p-Pa55-zzQ!';

        Livewire::test(MailSettings::class)
            ->set('data.smtp_host', 'mail.example.test')
            ->set('data.smtp_username', 'user@example.test')
            ->set('data.smtp_password', $secret)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('data.smtp_password', null)
            ->assertDontSee($secret);

        $this->assertSame($secret, app(Settings::class)->get('mail.smtp_password'));
        $row = Setting::query()->where('group', 'mail')->where('key', 'smtp_password')->first();
        $this->assertTrue((bool) $row->is_encrypted);
        $this->assertStringNotContainsString($secret, (string) $row->getRawOriginal('value'));

        // Rendered page + Livewire snapshot never contain the stored password.
        $page = Livewire::test(MailSettings::class);
        $page->assertDontSee($secret);
        $this->assertStringNotContainsString($secret, json_encode($page->snapshot));
        $this->get(MailSettings::getUrl())->assertOk()->assertDontSee($secret);

        // Saving again with an empty password keeps the stored one.
        $page->set('data.smtp_port', 465)->call('save')->assertHasNoErrors();
        $this->assertSame($secret, app(Settings::class)->get('mail.smtp_password'));

        // The audit log lists names only.
        foreach (AuditLog::query()->where('action', 'settings.updated')->get() as $log) {
            $this->assertStringNotContainsString($secret, json_encode($log->getAttributes()));
        }

        // Explicit clear.
        Livewire::test(MailSettings::class)->set('data.smtp_password_clear', true)->call('save')->assertHasNoErrors();
        $this->assertNull(app(Settings::class)->get('mail.smtp_password'));
    }

    public function test_mail_settings_validate_host_port_and_addresses(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(MailSettings::class)
            ->set('data.smtp_host', 'smtp://bad host')
            ->set('data.smtp_port', 70000)
            ->set('data.from_address', 'x')
            ->call('save')
            ->assertHasErrors(['data.smtp_host', 'data.smtp_port', 'data.from_address']);
    }

    public function test_security_settings_save_as_integers_and_enforce_bounds(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(SecuritySettings::class)
            ->set('data.login_max_attempts', 0)
            ->set('data.password_min_length', 4)
            ->call('save')
            ->assertHasErrors(['data.login_max_attempts', 'data.password_min_length']);

        Livewire::test(SecuritySettings::class)
            ->set('data.login_max_attempts', '7')
            ->set('data.login_lockout_minutes', '30')
            ->set('data.password_min_length', '12')
            ->set('data.session_lifetime_minutes', '90')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(7, settings('security.login_max_attempts'));
        $this->assertSame(30, settings('security.login_lockout_minutes'));
        $this->assertSame(12, settings('security.password_min_length'));
        $this->assertSame(90, settings('security.session_lifetime_minutes'));
    }

    public function test_gdpr_settings_save_retention_and_policy_versions(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(GdprSettings::class)
            ->set('data.policy_version', '2026-12')
            ->set('data.dpo_email', 'dpo@example.test')
            ->set('data.processing_notice', 'Datele sunt prelucrate pentru a răspunde solicitării.')
            ->set('data.retention_enabled', true)
            ->set('data.retention_audit_logs_months', 36)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('2026-12', settings('gdpr.policy_version'));
        $this->assertSame('Datele sunt prelucrate pentru a răspunde solicitării.', settings('gdpr.processing_notice'));
        $this->assertSame('dpo@example.test', settings('gdpr.dpo_email'));
        $this->assertTrue((bool) settings('gdpr.retention_enabled'));
        $this->assertSame(36, settings('gdpr.retention_audit_logs_months'));

        Livewire::test(GdprSettings::class)
            ->set('data.dpo_email', 'gresit')
            ->set('data.retention_audit_logs_months', 999)
            ->call('save')
            ->assertHasErrors(['data.dpo_email', 'data.retention_audit_logs_months']);
    }

    public function test_crm_settings_save_and_validate(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CrmSettings::class)
            ->set('data.max_discount_percent', 150)
            ->call('save')
            ->assertHasErrors(['data.max_discount_percent']);

        Livewire::test(CrmSettings::class)
            ->set('data.max_discount_percent', 15)
            ->set('data.quote_validity_days', 30)
            ->set('data.default_lead_assignee_id', $this->admin->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertEquals(15, settings('crm.max_discount_percent'));
        $this->assertSame(30, settings('crm.quote_validity_days'));
        $this->assertEquals($this->admin->id, settings('crm.default_lead_assignee_id'));
    }

    public function test_notification_settings_drive_the_notification_router(): void
    {
        $this->actingAs($this->admin);
        $reception = $this->userWithRole('reception');
        $inactive = $this->userWithRole('reception', ['is_active' => false]);
        $router = app(NotificationRouter::class);

        // Defaults before anything is configured.
        $this->assertTrue($router->recipientsFor('lead.created')->contains('id', $reception->id));
        $this->assertFalse($router->recipientsFor('lead.created')->contains('id', $inactive->id));
        $this->assertSame([], $router->extraEmailsFor('lead.created'));

        Livewire::test(NotificationSettings::class)
            ->set('data.'.NotificationSettings::field('lead.created', 'roles'), ['admin'])
            ->set('data.'.NotificationSettings::field('lead.created', 'emails'), ['birou@example.test', 'Sef@Example.test'])
            ->call('save')
            ->assertHasNoErrors();

        $recipients = $router->recipientsFor('lead.created');
        $this->assertTrue($recipients->contains('id', $this->admin->id));
        $this->assertFalse($recipients->contains('id', $reception->id));
        $this->assertEqualsCanonicalizing(['birou@example.test', 'sef@example.test'], $router->extraEmailsFor('lead.created'));

        Livewire::test(NotificationSettings::class)
            ->set('data.'.NotificationSettings::field('lead.created', 'emails'), ['nu-e-email'])
            ->call('save')
            ->assertHasErrors();
    }
}
