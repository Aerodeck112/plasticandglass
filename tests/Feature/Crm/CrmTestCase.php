<?php

namespace Tests\Feature\Crm;

use App\Models\User;
use Database\Seeders\ClaimDocumentTypesSeeder;
use Database\Seeders\PipelineStagesSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Base for the CRM feature tests: seeded RBAC + pipeline + claim document types, admin panel, faked disks and mail.
 */
abstract class CrmTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $manager;

    protected User $limited;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, PipelineStagesSeeder::class, ClaimDocumentTypesSeeder::class]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Storage::fake('private');
        Storage::fake('local');
        Mail::fake();

        $this->manager = $this->userWithRole('service-manager');
        $this->limited = $this->userWithRole('limited');
    }

    protected function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    protected function asManager(): static
    {
        $this->actingAs($this->manager);

        return $this;
    }

    protected function asLimited(): static
    {
        $this->actingAs($this->limited);

        return $this;
    }
}
