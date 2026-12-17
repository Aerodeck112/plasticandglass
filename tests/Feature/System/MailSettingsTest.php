<?php

namespace Tests\Feature\System;

use App\Filament\Pages\System\Settings\MailSettings;
use App\Mail\System\TestMail;
use App\Models\AuditLog;
use App\Services\System\DnsChecker;
use App\Services\System\MailConfigurator;
use App\Support\Settings;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

class MailSettingsTest extends SystemTestCase
{
    public function test_without_smtp_settings_the_mailers_keep_the_safe_fallback_transport(): void
    {
        app(MailConfigurator::class)->apply();

        $this->assertSame('transactional', config('mail.default'));
        $this->assertNotSame('smtp', config('mail.mailers.transactional.transport'));
        $this->assertNotSame('smtp', config('mail.mailers.marketing.transport'));
        $this->assertFalse(app(MailConfigurator::class)->isConfigured('transactional'));
    }

    public function test_mail_config_is_applied_from_settings_for_both_mailers(): void
    {
        $settings = app(Settings::class);
        $settings->set('mail.from_name', 'Service Test');
        $settings->set('mail.from_address', 'office@example.test');
        $settings->set('mail.reply_to', 'raspuns@example.test');
        $settings->set('mail.smtp_host', 'mail.example.test');
        $settings->set('mail.smtp_port', 465);
        $settings->set('mail.smtp_encryption', 'ssl');
        $settings->set('mail.smtp_username', 'office@example.test');
        $settings->setEncrypted('mail.smtp_password', 'parola-secreta');
        $settings->set('mail.marketing_from_address', 'news@news.example.test');
        $settings->set('mail.marketing_smtp_host', 'smtp.news.example.test');
        $settings->set('mail.marketing_smtp_encryption', 'tls');

        app(MailConfigurator::class)->apply();

        $t = config('mail.mailers.transactional');
        $this->assertSame('smtp', $t['transport']);
        $this->assertSame('smtps', $t['scheme']);
        $this->assertSame('mail.example.test', $t['host']);
        $this->assertSame(465, $t['port']);
        $this->assertSame('office@example.test', $t['username']);
        $this->assertSame('parola-secreta', $t['password']);
        $this->assertSame(['address' => 'office@example.test', 'name' => 'Service Test'], $t['from']);
        $this->assertSame('raspuns@example.test', $t['reply_to']['address']);
        $this->assertSame('office@example.test', config('mail.from.address'));

        $m = config('mail.mailers.marketing');
        $this->assertSame('smtp', $m['transport']);
        $this->assertSame('smtp', $m['scheme']);
        $this->assertSame('smtp.news.example.test', $m['host']);
        $this->assertSame(587, $m['port']);
        $this->assertTrue($m['require_tls']);
        $this->assertSame('news@news.example.test', $m['from']['address']);

        // The real mailer objects are built from that configuration.
        $transport = Mail::mailer('transactional')->getSymfonyTransport();
        $this->assertInstanceOf(\Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport::class, $transport);
        $this->assertSame('office@example.test', $transport->getUsername());
    }

    public function test_marketing_can_reuse_the_transactional_server_with_its_own_identity(): void
    {
        $settings = app(Settings::class);
        $settings->set('mail.from_address', 'office@example.test');
        $settings->set('mail.smtp_host', 'mail.example.test');
        $settings->set('mail.marketing_same_as_transactional', true);
        $settings->set('mail.marketing_from_address', 'news@example.test');

        $configurator = app(MailConfigurator::class);
        $configurator->apply();

        $this->assertSame('mail.example.test', config('mail.mailers.marketing.host'));
        $this->assertSame('news@example.test', config('mail.mailers.marketing.from.address'));
        $this->assertTrue($configurator->isConfigured('marketing'));
        $this->assertFalse($configurator->isConfigured('marketing', strict: true));
    }

    public function test_saving_the_page_applies_the_configuration_immediately(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(MailSettings::class)
            ->set('data.from_address', 'office@example.test')
            ->set('data.smtp_host', 'mail.example.test')
            ->set('data.smtp_port', 587)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('smtp', config('mail.mailers.transactional.transport'));
        $this->assertSame('mail.example.test', config('mail.mailers.transactional.host'));
    }

    public function test_test_email_action_sends_through_the_chosen_mailer(): void
    {
        $this->actingAs($this->admin);
        Mail::fake();

        Livewire::test(MailSettings::class)
            ->callAction('sendTest', ['mailer' => 'marketing', 'to' => 'dest@example.test'])
            ->assertHasNoActionErrors();

        Mail::assertSent(TestMail::class, fn (TestMail $mail): bool => $mail->hasTo('dest@example.test') && $mail->mailer === 'marketing');

        $log = AuditLog::query()->where('action', 'settings.mail_test')->first();
        $this->assertNotNull($log);
        $this->assertSame('marketing', $log->meta['mailer']);
    }

    public function test_test_email_action_validates_the_recipient(): void
    {
        $this->actingAs($this->admin);
        Mail::fake();

        Livewire::test(MailSettings::class)
            ->callAction('sendTest', ['mailer' => 'transactional', 'to' => 'gresit'])
            ->assertHasActionErrors(['to']);

        Mail::assertNothingSent();
    }

    public function test_test_email_reports_the_real_smtp_error_without_leaking_the_password(): void
    {
        $settings = app(Settings::class);
        $settings->set('mail.from_address', 'office@example.test');
        $settings->set('mail.smtp_host', '127.0.0.1');
        $settings->set('mail.smtp_port', 1); // nothing listens here → connection refused
        $settings->set('mail.smtp_encryption', 'none');
        $settings->setEncrypted('mail.smtp_password', 'parola-foarte-secreta');

        $result = app(MailConfigurator::class)->sendTest('transactional', 'dest@example.test');

        $this->assertFalse($result['ok']);
        $this->assertSame('smtp', $result['transport']);
        $this->assertNotEmpty($result['error']);
        $this->assertStringContainsString('127.0.0.1', $result['error']);
        $this->assertStringNotContainsString('parola-foarte-secreta', $result['error']);

        // …and the page shows it instead of claiming success.
        $this->actingAs($this->admin);
        Livewire::test(MailSettings::class)
            ->callAction('sendTest', ['mailer' => 'transactional', 'to' => 'dest@example.test'])
            ->assertNotified(__('system.mail.test.failed'));
    }

    public function test_test_email_warns_when_smtp_is_not_configured(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(MailSettings::class)
            ->callAction('sendTest', ['mailer' => 'transactional', 'to' => 'dest@example.test'])
            ->assertNotified(__('system.mail.test.not_configured_title'));
    }

    public function test_the_test_mail_renders_the_shared_layout_in_romanian(): void
    {
        app(Settings::class)->set('company.name', 'Firma Test');

        $html = (new TestMail('transactional'))->render();

        $this->assertStringContainsString('Mesaj de test', $html);
        $this->assertStringContainsString('Firma Test', $html);
        $this->assertStringNotContainsString('system.mail.', $html);
    }

    public function test_dns_checker_reports_spf_dkim_dmarc_with_an_injected_resolver(): void
    {
        $records = [
            'example.test' => ['v=spf1 include:_spf.example.test ~all', 'google-site-verification=abc'],
            '_dmarc.example.test' => ['v=DMARC1; p=none'],
            'selector1._domainkey.example.test' => ['v=DKIM1; k=rsa; p=MIGf'],
        ];
        $checker = (new DnsChecker)->resolveUsing(function (string $host) use (&$records): array {
            return $records[$host] ?? [];
        });

        $report = $checker->check('Example.test');
        $this->assertTrue($report['available']);
        $this->assertSame('ok', $report['spf']['status']);
        $this->assertSame('ok', $report['dkim']['status']);
        $this->assertSame('selector1', $report['dkim']['selector']);
        $this->assertSame('ok', $report['dmarc']['status']);

        $report = $checker->check('example.test', 'altul');
        $this->assertSame('missing', $report['dkim']['status']);

        $records['example.test'][] = 'v=spf1 -all';
        unset($records['_dmarc.example.test'], $records['selector1._domainkey.example.test']);
        $report = $checker->check('example.test');
        $this->assertSame('multiple', $report['spf']['status']);
        $this->assertSame('not_found', $report['dkim']['status']);
        $this->assertSame('missing', $report['dmarc']['status']);
    }

    public function test_dns_checker_fails_gracefully_when_lookups_are_impossible(): void
    {
        $report = (new DnsChecker)->resolveUsing(fn (string $host): ?array => null)->check('example.test');

        $this->assertFalse($report['available']);
        $this->assertSame('unknown', $report['spf']['status']);
        $this->assertSame('unknown', $report['dkim']['status']);
        $this->assertSame('unknown', $report['dmarc']['status']);

        $this->assertNull(DnsChecker::domainOf('fara-domeniu'));
        $this->assertNull(DnsChecker::domainOf('a@b'));
        $this->assertSame('example.test', DnsChecker::domainOf('Office@Example.TEST'));
    }

    public function test_dns_check_action_renders_the_report_with_setup_instructions(): void
    {
        $this->actingAs($this->admin);
        app(Settings::class)->set('mail.from_address', 'office@example.test');
        $this->app->instance(DnsChecker::class, (new DnsChecker)->resolveUsing(
            fn (string $host): array => $host === 'example.test' ? ['v=spf1 a mx ~all'] : [],
        ));

        Livewire::test(MailSettings::class)
            ->callAction('checkDns', ['mailer' => 'transactional'])
            ->assertHasNoActionErrors()
            ->assertSet('dnsReport.spf.status', 'ok')
            ->assertSet('dnsReport.dmarc.status', 'missing')
            ->assertSee('Verificare DNS pentru example.test')
            ->assertSee('Cum se configurează')
            ->assertSee('_dmarc.example.test');
    }

    public function test_dns_check_action_without_sender_address_only_warns(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(MailSettings::class)
            ->callAction('checkDns', ['mailer' => 'transactional'])
            ->assertNotified(__('system.mail.dns.no_domain'))
            ->assertSet('dnsReport', null);
    }
}
