<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Filesystem\Filesystem;
use Tests\TestCase;

/**
 * Base for Platform feature tests. Every path the platform writes to (backups, updater staging,
 * installer state, lock, .env) is redirected to a per-process temporary directory.
 */
abstract class PlatformTestCase extends TestCase
{
    protected string $tmp = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmp = sys_get_temp_dir().'/pg-platform-tests-'.getmypid().'-'.bin2hex(random_bytes(4));
        (new Filesystem)->ensureDirectoryExists($this->tmp.'/storage/app/public');
        (new Filesystem)->ensureDirectoryExists($this->tmp.'/storage/app/private');

        config([
            'platform.installed_lock' => $this->tmp.'/installed.lock',
            'platform.install.token_file' => $this->tmp.'/install-token.txt',
            'platform.install.state_file' => $this->tmp.'/install-state.json',
            'platform.install.public_path_file' => $this->tmp.'/public-path.txt',
            'platform.install.env_path' => $this->tmp.'/.env',
            'platform.backup.directory' => $this->tmp.'/backups',
            'platform.backup.work_directory' => $this->tmp.'/backups/.work',
            'platform.update.directory' => $this->tmp.'/updates',
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->tmp !== '') {
            (new Filesystem)->deleteDirectory($this->tmp);
        }

        parent::tearDown();
    }

    protected function seedRoles(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }
}
