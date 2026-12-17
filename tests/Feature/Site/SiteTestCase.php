<?php

namespace Tests\Feature\Site;

use App\Models\Media;
use App\Models\User;
use App\Support\Settings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Base for the public-site feature tests: empty database (no content, no company settings) unless a test adds some.
 */
abstract class SiteTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /** @param array<string, mixed> $values */
    protected function company(array $values): void
    {
        $settings = app(Settings::class);
        foreach ($values as $key => $value) {
            $settings->set('company.'.$key, $value);
        }
        $this->app->forgetScopedInstances();
    }

    protected function adminUser(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('marketing');

        return $user;
    }

    protected function media(array $attributes = []): Media
    {
        return Media::factory()->create($attributes + [
            'alt' => 'Fotografie de test',
            'variants' => [
                'webp_480' => 'test/v-480.webp',
                'webp_1200' => 'test/v-1200.webp',
            ],
        ]);
    }
}
