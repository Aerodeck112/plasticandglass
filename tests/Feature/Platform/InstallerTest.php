<?php

namespace Tests\Feature\Platform;

use App\Platform\Install\InstallState;
use App\Platform\Install\Preboot;
use Dotenv\Dotenv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;

require_once __DIR__.'/../../../app/Platform/Install/Preboot.php';

class InstallerTest extends PlatformTestCase
{
    use RefreshDatabase;

    private function authorise(): string
    {
        $token = app(InstallState::class)->token();
        $this->post('/install/token', ['token' => $token])->assertRedirect(route('install.index'));

        return $token;
    }

    public function test_not_installed_and_enforced_redirects_everything_to_the_installer(): void
    {
        config(['platform.install.enforce' => true]);

        $this->get('/')->assertRedirect('/install');
        $this->get('/admin/login')->assertRedirect('/install');
        $this->get('/up')->assertOk();
    }

    public function test_the_gate_is_off_outside_production_and_after_the_lock_exists(): void
    {
        $this->assertFalse((bool) config('platform.install.enforce'), 'tests / local development are never gated');

        config(['platform.install.enforce' => true]);
        app(InstallState::class)->lock();

        $this->get('/up')->assertOk();
        $this->assertNotSame(302, $this->get('/admin/login')->getStatusCode());
    }

    public function test_every_install_route_is_404_once_the_lock_exists(): void
    {
        $token = app(InstallState::class)->token();
        app(InstallState::class)->lock();

        $this->get('/install')->assertNotFound();
        $this->get('/install/token')->assertNotFound();
        $this->get('/install/database')->assertNotFound();
        $this->post('/install/token', ['token' => $token])->assertNotFound();
        $this->post('/install/run')->assertNotFound();
        $this->post('/install/finish')->assertNotFound();
    }

    public function test_steps_are_unreachable_without_the_token(): void
    {
        foreach (InstallState::STEPS as $step) {
            $this->get('/install/'.$step)->assertRedirect(route('install.token'));
            $this->post('/install/'.$step, [])->assertRedirect(route('install.token'));
        }

        $this->get('/install/token')->assertOk()->assertSee('install-token.txt');
        $this->assertFileExists($this->tmp.'/install-token.txt');
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->tmp.'/install-token.txt')), -4));
    }

    public function test_a_wrong_token_is_rejected_and_attempts_are_throttled(): void
    {
        RateLimiter::clear('install-token:127.0.0.1');
        $token = app(InstallState::class)->token();

        for ($i = 0; $i < 5; $i++) {
            $this->from('/install/token')->post('/install/token', ['token' => str_repeat('a', 40)])
                ->assertRedirect('/install/token')->assertSessionHasErrors('token');
        }

        // Even the correct token is refused while throttled.
        $this->from('/install/token')->post('/install/token', ['token' => $token])->assertSessionHasErrors('token');
        $this->get('/install/requirements')->assertRedirect(route('install.token'));

        RateLimiter::clear('install-token:127.0.0.1');
        $this->post('/install/token', ['token' => $token])->assertRedirect(route('install.index'));
        $this->get('/install/requirements')->assertOk()->assertSee('PHP');
    }

    public function test_steps_cannot_be_skipped_and_all_changes_require_post(): void
    {
        $this->authorise();

        $this->get('/install/admin')->assertRedirect(route('install.step', 'requirements'));
        $this->get('/install/run')->assertRedirect(route('install.step', 'requirements'));
        $this->post('/install/finish')->assertRedirect(route('install.step', 'requirements'));
        $this->assertFileDoesNotExist($this->tmp.'/installed.lock');
    }

    public function test_database_step_rejects_env_injection_attempts_before_touching_anything(): void
    {
        $this->authorise();
        $this->post('/install/requirements');

        $attempts = [
            ['host' => "localhost\nAPP_DEBUG=true"],
            ['host' => 'localhost" APP_DEBUG=true #'],
            ['database' => "db\nAPP_DEBUG=true"],
            ['username' => "user\r\nAPP_KEY=x"],
            ['password' => "pw\nAPP_DEBUG=true"],
            ['socket' => '/tmp/x.sock;rm -rf'],
            ['driver' => 'pgsql'],
        ];

        foreach ($attempts as $override) {
            $payload = $override + ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 3306, 'database' => 'db', 'username' => 'u', 'password' => 'p'];

            $this->from('/install/database')->post('/install/database', $payload)
                ->assertRedirect('/install/database')->assertSessionHasErrors(array_key_first($override));
        }

        $this->assertNull(app(InstallState::class)->get('database'));
        $this->assertFileDoesNotExist($this->tmp.'/.env');
    }

    public function test_site_and_admin_steps_validate_input(): void
    {
        $this->authorise();
        $state = app(InstallState::class);
        $state->complete('requirements');
        $state->complete('database');

        $this->from('/install/site')->post('/install/site', ['name' => 'X', 'url' => "http://a.test\" APP_DEBUG=true", 'timezone' => 'Europe/Bucharest'])
            ->assertSessionHasErrors('url');
        $this->from('/install/site')->post('/install/site', ['name' => 'X', 'url' => 'javascript:alert(1)', 'timezone' => 'Mars/Phobos'])
            ->assertSessionHasErrors(['url', 'timezone']);
        $this->post('/install/site', ['name' => 'Plastic and Glass', 'url' => 'https://example.test/', 'timezone' => 'Europe/Bucharest'])
            ->assertRedirect(route('install.step', 'admin'));
        $this->assertSame('https://example.test', $state->get('site.url'));

        $this->from('/install/admin')->post('/install/admin', ['name' => 'Admin', 'email' => 'a@example.test', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');
        $this->post('/install/admin', ['name' => 'Admin', 'email' => 'A@Example.test', 'password' => 'Parola-Lunga-2027', 'password_confirmation' => 'Parola-Lunga-2027'])
            ->assertRedirect(route('install.step', 'mail'));

        // Only a hash is kept, and the state file on disk is encrypted.
        $this->assertSame('a@example.test', $state->get('admin.email'));
        $this->assertNull($state->get('admin.password'));
        $raw = (string) file_get_contents($this->tmp.'/install-state.json');
        $this->assertStringNotContainsString('example.test', $raw);
        $this->assertStringNotContainsString('Parola-Lunga-2027', $raw);
    }

    public function test_installer_pages_are_self_contained(): void
    {
        $html = (string) $this->get('/install/token')->assertOk()->getContent();

        $this->assertStringContainsString('lang="ro"', $html);
        $this->assertStringNotContainsString('/build/', $html, 'the installer must not depend on Vite assets');
        $this->assertDoesNotMatchRegularExpression('#<(script|link)[^>]+(src|href)="https?://(?!localhost)#', $html);
    }

    public function test_preboot_creates_a_production_env_with_a_fresh_key_and_never_overwrites(): void
    {
        $base = $this->tmp.'/app';
        mkdir($base.'/vendor', 0755, true);
        file_put_contents($base.'/vendor/autoload.php', '<?php');
        copy(base_path('.env.example'), $base.'/.env.example');

        $this->assertNull(Preboot::check($base));

        $env = Dotenv::parse((string) file_get_contents($base.'/.env'));
        $this->assertSame('production', $env['APP_ENV']);
        $this->assertSame('false', $env['APP_DEBUG']);
        $this->assertSame('file', $env['SESSION_DRIVER']);
        $this->assertSame('file', $env['CACHE_STORE']);
        $this->assertMatchesRegularExpression('/^base64:[A-Za-z0-9+\/]{43}=$/', $env['APP_KEY']);
        $this->assertSame('0600', substr(sprintf('%o', fileperms($base.'/.env')), -4));
        $this->assertDirectoryExists($base.'/storage/framework/sessions');

        $key = $env['APP_KEY'];
        $this->assertNull(Preboot::check($base));
        $this->assertSame($key, Dotenv::parse((string) file_get_contents($base.'/.env'))['APP_KEY']);

        // Installed but .env lost: refuse to invent a new key.
        unlink($base.'/.env');
        touch($base.'/storage/app/installed.lock');
        $problem = Preboot::check($base);
        $this->assertNotNull($problem);
        $this->assertFileDoesNotExist($base.'/.env');
        $page = Preboot::render($problem);
        $this->assertStringContainsString('lang="ro"', $page);
        $this->assertStringNotContainsString($base, $page, 'no server paths in the error page');
    }

    public function test_preboot_reports_old_php_and_missing_vendor_in_romanian(): void
    {
        $base = $this->tmp.'/app2';
        mkdir($base, 0755, true);

        $this->assertStringContainsString('PHP', Preboot::check($base, 80200)['title']);
        $this->assertStringContainsString('incomplete', Preboot::check($base)['title']);
        $this->assertFileDoesNotExist($base.'/.env');
    }
}
