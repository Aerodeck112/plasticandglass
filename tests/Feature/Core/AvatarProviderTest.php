<?php

namespace Tests\Feature\Core;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AvatarProviderTest extends TestCase
{
    use RefreshDatabase;

    public function test_panel_avatars_are_local_svg_initials_and_no_third_party_host_is_contacted(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create(['name' => 'Ștefan Ionescu', 'is_active' => true]);
        $user->assignRole('super-admin');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $url = Filament::getUserAvatarUrl($user);

        $this->assertStringStartsWith('data:image/svg+xml;base64,', $url);
        $this->assertStringContainsString('>ȘI</text>', (string) base64_decode(substr($url, 26)));

        $response = $this->actingAs($user)->get('/admin')->assertOk();
        $this->assertStringNotContainsString('ui-avatars.com', (string) $response->getContent());
        $this->assertStringNotContainsString('ui-avatars.com', (string) $response->headers->get('Content-Security-Policy'));
    }
}
