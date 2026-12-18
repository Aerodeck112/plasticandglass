<?php

namespace Tests\Feature\System;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Base for the System / GDPR feature tests: seeded RBAC, admin panel as current panel, faked private disk.
 */
abstract class SystemTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected User $admin;

    protected User $limited;

    protected string $privateRoot = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        // Like Storage::fake('private'), but in a per-process directory: Storage::fake() shares one folder between
        // all PHPUnit processes on the machine and wipes it on every setUp, which breaks concurrent runs.
        $this->privateRoot = sys_get_temp_dir().'/pg-system-tests-'.getmypid().'/private';
        (new Filesystem)->deleteDirectory($this->privateRoot);
        (new Filesystem)->ensureDirectoryExists($this->privateRoot);
        Storage::set('private', Storage::createLocalDriver(['root' => $this->privateRoot, 'throw' => false]));

        $this->superAdmin = $this->userWithRole('super-admin');
        $this->admin = $this->userWithRole('admin');
        $this->limited = $this->userWithRole('limited');
    }

    protected function tearDown(): void
    {
        if ($this->privateRoot !== '') {
            (new Filesystem)->deleteDirectory(dirname($this->privateRoot));
        }

        parent::tearDown();
    }

    protected function userWithRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes + ['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }
}
