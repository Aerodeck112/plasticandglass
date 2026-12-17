<?php

namespace Tests\Feature\Core;

use App\Models\Role;
use App\Models\User;
use App\Support\Permissions;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class RbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_all_roles_and_permissions_exist_with_romanian_labels(): void
    {
        $this->assertSame(count(Permissions::all()), Permission::query()->count());
        $this->assertSame(1 + 36 * 4 + 11, Permission::query()->count());

        foreach (['admin.access', 'leads.view', 'leads.assign', 'quotes.send', 'quotes.approve_discount', 'claims.export', 'prospects.approve',
            'email_marketing.approve', 'email_marketing.send', 'backups.restore', 'updates.install', 'settings.manage', 'gdpr.process',
            'work_orders.update', 'before_after.delete', 'audit_log.view'] as $name) {
            $this->assertTrue(Permission::query()->where('name', $name)->exists(), "Missing permission {$name}");
        }

        $this->assertFalse(Permission::query()->where('name', 'users.impersonate')->exists());

        $this->assertSame(Permissions::ROLES, Role::query()->orderBy('id')->pluck('label', 'name')->all());
        $this->assertSame('Recepție', Role::findByName('reception')->label);
        $this->assertSame('Consultant daune', Role::findByName('claims-consultant')->display_name);
    }

    public function test_seeder_is_idempotent_and_preserves_manual_changes(): void
    {
        $reception = Role::findByName('reception');
        $reception->revokePermissionTo('quotes.send');
        $reception->givePermissionTo('claims.export');

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertSame(count(Permissions::all()), Permission::query()->count());
        $this->assertSame(count(Permissions::ROLES), Role::query()->count());

        $reception = Role::findByName('reception');
        $this->assertFalse($reception->hasPermissionTo('quotes.send'));
        $this->assertTrue($reception->hasPermissionTo('claims.export'));
    }

    public function test_super_admin_bypasses_every_check(): void
    {
        $user = User::factory()->withRole('super-admin')->create();

        $this->assertTrue($user->can('updates.install'));
        $this->assertTrue($user->can('some.undefined-ability'));
        $this->assertTrue(Gate::forUser($user)->allows('anything-at-all'));
        $this->assertTrue($user->canAccessPanel(Filament::getPanel('admin')));
        $this->assertTrue($user->isSuperAdmin());
    }

    public function test_admin_has_everything_except_platform_critical_operations(): void
    {
        $user = User::factory()->withRole('admin')->create();

        $this->assertTrue($user->can('settings.manage'));
        $this->assertTrue($user->can('users.create'));
        $this->assertTrue($user->can('email_marketing.send'));
        $this->assertFalse($user->can('updates.install'));
        $this->assertFalse($user->can('backups.restore'));
        $this->assertFalse($user->can('some.undefined-ability'));
    }

    public function test_limited_role_can_only_enter_the_panel(): void
    {
        $user = User::factory()->withRole('limited')->create();

        $this->assertTrue($user->canAccessPanel(Filament::getPanel('admin')));
        $this->assertTrue($user->can('dashboard.view'));

        foreach (array_diff(Permissions::all(), ['admin.access', 'dashboard.view', 'notifications.view']) as $permission) {
            $this->assertFalse($user->can($permission), "Limited role must not have {$permission}");
        }
    }

    public function test_role_matrix_follows_least_privilege(): void
    {
        $can = fn (string $role, string $permission): bool => Role::findByName($role)->hasPermissionTo($permission);

        // every role may enter the panel
        foreach (array_keys(Permissions::ROLES) as $role) {
            $this->assertTrue($can($role, 'admin.access'));
        }

        $this->assertTrue($can('service-manager', 'quotes.approve_discount'));
        $this->assertTrue($can('service-manager', 'leads.assign'));
        $this->assertFalse($can('service-manager', 'settings.manage'));
        $this->assertFalse($can('service-manager', 'users.create'));

        $this->assertTrue($can('reception', 'leads.create'));
        $this->assertTrue($can('reception', 'appointments.delete'));
        $this->assertFalse($can('reception', 'leads.delete'));
        $this->assertFalse($can('reception', 'quotes.approve_discount'));
        $this->assertFalse($can('reception', 'claims.export'));

        $this->assertTrue($can('claims-consultant', 'claims.update'));
        $this->assertTrue($can('claims-consultant', 'claims.export'));
        $this->assertFalse($can('claims-consultant', 'claims.delete'));
        $this->assertFalse($can('claims-consultant', 'pages.view'));

        $this->assertTrue($can('workshop-lead', 'work_orders.update'));
        $this->assertFalse($can('workshop-lead', 'quotes.update'));
        $this->assertFalse($can('workshop-lead', 'customers.update'));

        $this->assertTrue($can('marketing', 'blog.delete'));
        $this->assertTrue($can('marketing', 'email_marketing.create'));
        $this->assertFalse($can('marketing', 'email_marketing.approve'));
        $this->assertFalse($can('marketing', 'email_marketing.send'));
        $this->assertFalse($can('marketing', 'leads.view'));

        $this->assertTrue($can('b2b-agent', 'prospects.update'));
        $this->assertFalse($can('b2b-agent', 'prospects.approve'));
        $this->assertFalse($can('b2b-agent', 'email_marketing.send'));

        // only the two administrator roles manage settings / users / roles
        foreach (['service-manager', 'reception', 'claims-consultant', 'workshop-lead', 'marketing', 'b2b-agent', 'limited'] as $role) {
            foreach (['settings.manage', 'users.update', 'roles.update', 'backups.create', 'updates.install', 'audit_log.view', 'gdpr.process'] as $permission) {
                $this->assertFalse($can($role, $permission), "{$role} must not have {$permission}");
            }
        }
    }

    public function test_panel_access_requires_active_user_with_permission(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertFalse(User::factory()->create()->canAccessPanel($panel)); // no role
        $this->assertFalse(User::factory()->inactive()->withRole('admin')->create()->canAccessPanel($panel));
        $this->assertFalse(User::factory()->inactive()->withRole('super-admin')->create()->canAccessPanel($panel));
        $this->assertTrue(User::factory()->withRole('reception')->create()->canAccessPanel($panel));
    }

    public function test_admin_panel_http_access(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertOk();

        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
        $this->actingAs(User::factory()->withRole('limited')->create())->get('/admin')->assertOk();
    }

    public function test_permission_labels_are_romanian(): void
    {
        $this->assertSame('Solicitări: vizualizare', Permissions::label('leads.view'));
        $this->assertSame('Oferte: aprobare discount', Permissions::label('quotes.approve_discount'));

        foreach (Permissions::all() as $permission) {
            $this->assertStringNotContainsString('permissions.', Permissions::label($permission), "Missing label for {$permission}");
        }

        $this->assertArrayHasKey('leads', Permissions::grouped());
    }
}
