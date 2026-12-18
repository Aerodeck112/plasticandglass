<?php

namespace Tests\Feature\Platform;

use App\Filament\Pages\Platform\SystemStatus;
use App\Platform\Health\LogTail;
use App\Platform\Health\SystemHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

class SystemStatusTest extends PlatformTestCase
{
    use RefreshDatabase;

    public function test_log_masking_hides_secrets_and_personal_data(): void
    {
        $line = 'local.ERROR: login failed {"email":"ion.pop@example.ro","password":"SuperSecret1!","api_key":"sk-live-abcdefghijklmnop1234","phone":"0722 123 456"} '
            .'DB_PASSWORD=hunter2 Authorization: Bearer abc.def.ghi mysql://pg:topsecret@127.0.0.1/db APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= token=9f8e7d6c5b4a39281706f5e4d3c2b1a09f8e7d6c';

        $masked = LogTail::mask($line);

        foreach (['SuperSecret1!', 'sk-live-abcdefghijklmnop1234', 'hunter2', 'abc.def.ghi', 'topsecret', 'ion.pop@example.ro', '0722 123 456', 'AAAAAAAAAAAA', '9f8e7d6c5b4a'] as $secret) {
            $this->assertStringNotContainsString($secret, $masked, $secret);
        }

        $this->assertStringContainsString('local.ERROR: login failed', $masked);
    }

    public function test_status_page_requires_settings_manage_and_manages_failed_jobs(): void
    {
        $this->seedRoles();
        $uuid = (string) Str::uuid();
        DB::table('failed_jobs')->insert(['uuid' => $uuid, 'connection' => 'database', 'queue' => 'default',
            'payload' => json_encode(['displayName' => 'App\\Jobs\\DemoJob', 'job' => 'x', 'data' => []]),
            'exception' => "RuntimeException: smtp password=secret123 failed\n#0 trace", 'failed_at' => now()]);

        $this->actingAs($this->userWithRole('limited'));
        $this->assertFalse(SystemStatus::canAccess());
        Livewire::test(SystemStatus::class)->assertForbidden();

        $this->actingAs($this->userWithRole('super-admin'));
        Livewire::test(SystemStatus::class)
            ->assertOk()
            ->assertSee('Versiune aplicație')
            ->assertSee(config('platform.version'))
            ->assertSee('App\\Jobs\\DemoJob')
            ->assertDontSee('secret123')
            ->call('retryJob', 'not-a-uuid')
            ->callAction('deleteJob', arguments: ['uuid' => $uuid])
            ->assertDontSee('App\\Jobs\\DemoJob');

        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->get(SystemStatus::getUrl())->assertOk();
    }

    public function test_web_cron_secret_is_shown_once_and_stored_hashed(): void
    {
        $this->seedRoles();
        $this->actingAs($this->userWithRole('super-admin'));

        $component = Livewire::test(SystemStatus::class)->callAction('regenerateWebCron');
        $url = (string) $component->get('webCronUrl');

        $this->assertMatchesRegularExpression('#/cron/[A-Za-z0-9]{48}$#', $url);
        $secret = substr($url, -48);
        $this->assertSame(hash('sha256', $secret), settings('security.web_cron_secret_hash'));
        $this->assertSame(0, DB::table('settings')->where('value', 'like', '%'.$secret.'%')->count());
    }

    public function test_doctor_command_reports_checks(): void
    {
        $checks = app(SystemHealth::class)->checks();
        $this->assertContains('cron', array_column($checks, 'key'));

        $this->artisan('platform:doctor')->expectsOutputToContain('Cron activ')->assertFailed(); // no cron heartbeat in tests
        $this->artisan('platform:doctor', ['--json' => true])->expectsOutputToContain('"checks"');
    }
}
