<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Platform\Support\Maintenance;
use Illuminate\Foundation\Http\MaintenanceModeBypassCookie;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Livewire\Mechanisms\HandleRequests\HandleRequests;

/**
 * During maintenance the admin sign-in page keeps working so an operator who lost the session in the
 * middle of an update / restore can authenticate again; everything else stays behind the 503 page.
 */
class MaintenanceSignInTest extends PlatformTestCase
{
    use RefreshDatabase;

    private string $secret = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        $this->secret = app(Maintenance::class)->enable(120);
    }

    protected function tearDown(): void
    {
        app(Maintenance::class)->disable();

        parent::tearDown();
    }

    private function operator(string $role): User
    {
        $user = User::factory()->create(['is_active' => true, 'email' => $role.'@example.test', 'password' => Hash::make('Parola-Corecta-2027!')]);
        $user->assignRole($role);

        return $user;
    }

    /** Posts a real Livewire update for the component rendered at $page (goes through the global middleware). */
    private function livewireCall(string $page, array $updates, string $method): TestResponse
    {
        $html = $this->get($page)->assertOk()->getContent();

        $this->assertSame(1, preg_match('/wire:snapshot="([^"]+)"/', $html, $snapshot));
        $this->assertSame(1, preg_match('/<meta name="csrf-token" content="([^"]+)"/', $html, $token));

        return $this->postJson(app(HandleRequests::class)->getUpdateUri(), [
            '_token' => $token[1],
            'components' => [[
                'snapshot' => html_entity_decode($snapshot[1], ENT_QUOTES),
                'updates' => $updates,
                'calls' => [['path' => '', 'method' => $method, 'params' => []]],
            ]],
        ], ['X-Livewire' => '1', 'X-CSRF-TOKEN' => $token[1]]);
    }

    public function test_only_the_login_page_is_reachable_during_maintenance(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('wire:snapshot', false);
        // The Livewire runtime the login page loads is served by PHP.
        $this->get(str_replace('/update', '/livewire.js', app(HandleRequests::class)->getUpdateUri()))->assertOk();

        foreach (['/', '/admin', '/admin/platform/updates', '/contact', '/admin/password-reset/request'] as $path) {
            $this->get($path)->assertStatus(503);
        }

        $this->post('/admin/login')->assertStatus(503);
        $this->post('/admin/logout')->assertStatus(503);
    }

    public function test_livewire_updates_are_accepted_only_for_the_login_component(): void
    {
        $uri = app(HandleRequests::class)->getUpdateUri();

        $this->postJson($uri, [], ['X-Livewire' => '1'])->assertStatus(503);
        $this->postJson($uri, ['components' => [['snapshot' => json_encode(['memo' => ['name' => 'App\\Filament\\Pages\\Platform\\Updates']]), 'updates' => [], 'calls' => []]]], ['X-Livewire' => '1'])->assertStatus(503);
        // One login component does not open the door for other components in the same request.
        $this->postJson($uri, ['components' => [
            ['snapshot' => json_encode(['memo' => ['name' => 'Filament\\Auth\\Pages\\Login']]), 'updates' => [], 'calls' => []],
            ['snapshot' => json_encode(['memo' => ['name' => 'App\\Filament\\Pages\\Platform\\Updates']]), 'updates' => [], 'calls' => []],
        ]], ['X-Livewire' => '1'])->assertStatus(503);

        // A forged login snapshot passes the maintenance gate but is rejected by Livewire's checksum.
        $forged = $this->postJson($uri, ['components' => [['snapshot' => json_encode(['data' => [], 'memo' => ['id' => 'x', 'name' => 'Filament\\Auth\\Pages\\Login'], 'checksum' => 'nope']), 'updates' => [], 'calls' => []]]], ['X-Livewire' => '1']);
        $this->assertNotSame(503, $forged->status());
        $this->assertGreaterThanOrEqual(400, $forged->status());
    }

    public function test_an_operator_can_sign_in_during_maintenance_and_reach_the_updates_page(): void
    {
        $this->operator('super-admin');

        $response = $this->livewireCall('/admin/login', ['data.email' => 'super-admin@example.test', 'data.password' => 'Parola-Corecta-2027!'], 'authenticate');

        $response->assertOk();
        $this->assertAuthenticated();

        $cookie = $response->getCookie('laravel_maintenance', false);
        $this->assertNotNull($cookie, 'the operator receives the maintenance bypass cookie');
        $this->assertTrue(MaintenanceModeBypassCookie::isValid($cookie->getValue(), $this->secret), 'the cookie is sent unencrypted and is valid');
        $this->assertDatabaseHas('audit_logs', ['action' => 'maintenance.operator_signed_in']);

        $this->withUnencryptedCookie('laravel_maintenance', $cookie->getValue())->get('/admin/platform/updates')->assertOk();
    }

    public function test_wrong_credentials_and_non_operators_stay_behind_the_maintenance_page(): void
    {
        $this->operator('admin'); // has neither updates.install nor backups.restore

        $failed = $this->livewireCall('/admin/login', ['data.email' => 'admin@example.test', 'data.password' => 'gresit'], 'authenticate');
        $failed->assertOk();
        $this->assertGuest();
        $this->assertNull($failed->getCookie('laravel_maintenance', false));

        $response = $this->livewireCall('/admin/login', ['data.email' => 'admin@example.test', 'data.password' => 'Parola-Corecta-2027!'], 'authenticate');
        $response->assertOk();
        $this->assertAuthenticated();
        $this->assertNull($response->getCookie('laravel_maintenance', false));

        $this->get('/admin')->assertStatus(503);
        $this->get('/admin/platform/updates')->assertStatus(503);
    }
}
