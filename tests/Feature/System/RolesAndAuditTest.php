<?php

namespace Tests\Feature\System;

use App\Filament\Pages\System\MyNotifications;
use App\Filament\Resources\System\AuditLogResource;
use App\Filament\Resources\System\AuditLogResource\Pages\ListAuditLogs;
use App\Filament\Resources\System\RoleResource;
use App\Filament\Resources\System\RoleResource\Pages\CreateRole;
use App\Filament\Resources\System\RoleResource\Pages\EditRole;
use App\Filament\Resources\System\RoleResource\Pages\ListRoles;
use App\Filament\Resources\System\RoleResource\Pages\ViewRole;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Role;
use App\Services\System\AuditPresenter;
use Filament\Notifications\Notification;
use Livewire\Livewire;

class RolesAndAuditTest extends SystemTestCase
{
    // ------------------------------------------------------------ roles

    public function test_roles_list_and_matrix_render_and_are_permission_gated(): void
    {
        $this->actingAs($this->admin);
        $reception = Role::findByName('reception');

        $this->get(RoleResource::getUrl('index'))->assertOk()->assertSee('Recepție');
        $this->get(RoleResource::getUrl('edit', ['record' => $reception]))
            ->assertOk()
            ->assertSee(__('permissions.modules.leads'))
            ->assertSee(__('permissions.modules.settings'));

        $this->actingAs($this->limited);
        $this->get(RoleResource::getUrl('index'))->assertForbidden();
        $this->get(RoleResource::getUrl('edit', ['record' => $reception]))->assertForbidden();
        $this->get(RoleResource::getUrl('create'))->assertForbidden();
    }

    public function test_matrix_saves_grouped_permissions_and_audits_the_change(): void
    {
        $this->actingAs($this->admin);
        $role = Role::findByName('reception');
        $this->assertFalse($role->hasPermissionTo('leads.delete'));
        $this->assertTrue($role->hasPermissionTo('quotes.send'));

        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
            ->assertFormSet(fn (array $state): bool => in_array('leads.view', $state['perm_leads'], true) && ! in_array('leads.delete', $state['perm_leads'], true))
            ->fillForm([
                'perm_leads' => ['leads.view', 'leads.create', 'leads.update', 'leads.delete'],
                'perm_quotes' => ['quotes.view'],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $role = Role::findByName('reception');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertTrue($role->hasPermissionTo('leads.delete'));
        $this->assertFalse($role->hasPermissionTo('quotes.send'));
        $this->assertTrue($role->hasPermissionTo('appointments.view')); // untouched groups stay
        $this->assertSame('reception', $role->name);

        $log = AuditLog::query()->where('action', 'role.permissions_changed')->latest('id')->first();
        $this->assertContains('leads.delete', $log->meta['added']);
        $this->assertContains('quotes.send', $log->meta['removed']);
    }

    public function test_super_admin_role_is_read_only_for_everyone(): void
    {
        $role = Role::findByName('super-admin');

        $this->actingAs($this->superAdmin);
        $this->assertFalse(RoleResource::canEdit($role));
        $this->assertFalse(RoleResource::canDelete($role));
        $this->get(RoleResource::getUrl('edit', ['record' => $role]))->assertForbidden();
        $this->get(RoleResource::getUrl('view', ['record' => $role]))->assertOk();
        Livewire::test(ViewRole::class, ['record' => $role->getRouteKey()])->assertOk();
        Livewire::test(ListRoles::class)
            ->assertTableActionHidden('edit', $role)
            ->assertTableActionHidden('delete', $role);
    }

    public function test_system_roles_cannot_be_deleted_or_renamed_but_custom_empty_roles_can(): void
    {
        $this->actingAs($this->admin);
        $system = Role::findByName('marketing');

        $this->assertFalse(RoleResource::canDelete($system));
        Livewire::test(ListRoles::class)->assertTableActionHidden('delete', $system);

        Livewire::test(EditRole::class, ['record' => $system->getRouteKey()])
            ->set('data.name', 'redenumit')
            ->call('save');
        $this->assertSame('marketing', $system->fresh()->name);

        Livewire::test(CreateRole::class)
            ->fillForm(['label' => 'Casierie', 'name' => 'casierie', 'perm_quotes' => ['quotes.view']])
            ->call('create')
            ->assertHasNoFormErrors();

        $custom = Role::findByName('casierie');
        $this->assertTrue($custom->hasPermissionTo('quotes.view'));
        $this->assertSame(1, $custom->permissions()->count());

        // In use → not deletable.
        $holder = $this->userWithRole('casierie');
        $this->assertFalse(RoleResource::canDelete($custom));
        $holder->syncRoles(['limited']);
        $this->assertTrue(RoleResource::canDelete($custom));

        Livewire::test(ListRoles::class)->callTableAction('delete', $custom);
        $this->assertNull(Role::query()->where('name', 'casierie')->first());
        $this->assertTrue(AuditLog::query()->where('action', 'role.deleted')->exists());
    }

    public function test_role_form_validates_identifier_and_uniqueness(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateRole::class)
            ->fillForm(['label' => '', 'name' => 'Nume Greșit'])
            ->call('create')
            ->assertHasFormErrors(['label', 'name']);

        Livewire::test(CreateRole::class)
            ->fillForm(['label' => 'Dublură', 'name' => 'admin'])
            ->call('create')
            ->assertHasFormErrors(['name']);
    }

    public function test_non_super_admin_cannot_grant_permissions_they_lack_through_a_role(): void
    {
        $this->actingAs($this->admin); // admin lacks updates.install and backups.restore
        $role = Role::findByName('marketing');

        // Forged state: permissions the admin does not hold are never granted.
        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
            ->set('data.perm_updates', ['updates.install'])
            ->set('data.perm_backups', ['backups.restore'])
            ->call('save');

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $role = Role::findByName('marketing');
        $this->assertFalse($role->hasPermissionTo('updates.install'));
        $this->assertFalse($role->hasPermissionTo('backups.restore'));

        // A permission the admin holds can be granted.
        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
            ->fillForm(['perm_backups' => ['backups.view']])
            ->call('save')
            ->assertHasNoFormErrors();

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertTrue(Role::findByName('marketing')->hasPermissionTo('backups.view'));

        // A permission the role already has but the actor lacks survives an edit by that actor.
        Role::findByName('marketing')->givePermissionTo('updates.install');
        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
            ->fillForm(['label' => 'Marketing și conținut'])
            ->call('save')
            ->assertHasNoFormErrors();

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertTrue(Role::findByName('marketing')->hasPermissionTo('updates.install'));
        $this->assertSame('Marketing și conținut', Role::findByName('marketing')->label);
    }

    // ------------------------------------------------------------ audit log

    public function test_audit_log_is_gated_and_read_only(): void
    {
        $this->actingAs($this->limited);
        $this->get(AuditLogResource::getUrl('index'))->assertForbidden();

        $this->actingAs($this->admin);
        $this->get(AuditLogResource::getUrl('index'))->assertOk();
        $this->assertFalse(AuditLogResource::canCreate());
        $log = audit('settings.updated', null, ['group' => 'company']);
        $this->assertFalse(AuditLogResource::canEdit($log));
        $this->assertFalse(AuditLogResource::canDelete($log));
        $this->assertArrayNotHasKey('create', AuditLogResource::getPages());
        $this->assertArrayNotHasKey('edit', AuditLogResource::getPages());
    }

    public function test_audit_log_filters_by_user_action_and_subject(): void
    {
        $this->actingAs($this->admin);
        $customer = Customer::factory()->create();

        $mine = AuditLog::query()->create(['user_id' => $this->admin->id, 'action' => 'settings.updated', 'meta' => ['group' => 'mail']]);
        $other = AuditLog::query()->create(['user_id' => $this->superAdmin->id, 'action' => 'user.deactivated', 'subject_type' => $this->limited->getMorphClass(), 'subject_id' => $this->limited->id]);
        $onCustomer = AuditLog::query()->where('subject_type', $customer->getMorphClass())->where('subject_id', $customer->id)->firstOrFail();

        Livewire::test(ListAuditLogs::class)
            ->assertCanSeeTableRecords([$mine, $other, $onCustomer])
            ->filterTable('user_id', $this->superAdmin->id)
            ->assertCanSeeTableRecords([$other])
            ->assertCanNotSeeTableRecords([$mine])
            ->resetTableFilters()
            ->filterTable('action', 'settings.updated')
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$other, $onCustomer])
            ->resetTableFilters()
            ->filterTable('subject_type', $customer->getMorphClass())
            ->assertCanSeeTableRecords([$onCustomer])
            ->assertCanNotSeeTableRecords([$mine, $other])
            ->resetTableFilters()
            ->filterTable('period', ['from' => now()->addDay()->toDateString()])
            ->assertCanNotSeeTableRecords([$mine, $other, $onCustomer]);
    }

    public function test_audit_details_show_the_before_after_diff(): void
    {
        $this->actingAs($this->admin);
        $customer = Customer::factory()->create(['city' => 'Brașov']);
        $customer->update(['city' => 'Cluj-Napoca']);

        $log = AuditLog::query()->where('subject_type', $customer->getMorphClass())->where('action', 'like', '%updated')->latest('id')->firstOrFail();

        $rows = AuditPresenter::diff($log);
        $city = collect($rows)->firstWhere('field', 'city');
        $this->assertSame('Brașov', $city['old']);
        $this->assertSame('Cluj-Napoca', $city['new']);

        // The row action opens the details modal (its body is a Livewire partial, so the view is rendered here).
        $component = Livewire::test(ListAuditLogs::class)->mountTableAction('details', $log);
        $this->assertSame('details', $component->instance()->mountedActions[0]['name'] ?? null);

        $html = view('filament.system.audit-diff', ['log' => $log, 'rows' => $rows, 'meta' => AuditPresenter::flatten((array) $log->meta)])->render();
        $this->assertStringContainsString('Brașov', $html);
        $this->assertStringContainsString('Cluj-Napoca', $html);
        $this->assertStringContainsString('Valoare veche', $html);
    }

    public function test_audit_csv_export_respects_filters_and_neutralises_formulas(): void
    {
        $this->actingAs($this->admin);
        AuditLog::query()->create(['user_id' => $this->admin->id, 'action' => 'settings.updated', 'meta' => ['note' => '=HYPERLINK("http://x")'], 'ip' => '203.0.113.9']);
        AuditLog::query()->create(['user_id' => $this->admin->id, 'action' => 'user.deactivated']);

        $component = Livewire::test(ListAuditLogs::class)->filterTable('action', 'settings.updated');
        $response = $component->instance()->exportCsv();

        ob_start();
        $response->sendContent();
        $csv = (string) ob_get_clean();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Cod acțiune', $csv);
        $this->assertStringContainsString('settings.updated', $csv);
        $this->assertStringContainsString('203.0.113.9', $csv);
        $this->assertStringNotContainsString('user.deactivated', $csv);
        $this->assertSame("'=SUM(A1)", AuditPresenter::csvSafe('=SUM(A1)'));
        $this->assertSame("'+40", AuditPresenter::csvSafe('+40'));
        $this->assertTrue(AuditLog::query()->where('action', 'audit_log.exported')->exists());

        Livewire::test(ListAuditLogs::class)->callAction('exportCsv')->assertFileDownloaded();
    }

    // ------------------------------------------------------------ own notifications

    public function test_user_sees_and_manages_only_their_own_notifications(): void
    {
        Notification::make()->title('Ofertă acceptată')->body('PG-Q-1')->sendToDatabase($this->admin);
        Notification::make()->title('A doua')->sendToDatabase($this->admin);
        Notification::make()->title('Străină')->sendToDatabase($this->superAdmin);

        $own = $this->admin->notifications()->get()->firstWhere('data.title', 'Ofertă acceptată');
        $foreign = $this->superAdmin->notifications()->first();

        $this->actingAs($this->admin);
        $this->get(MyNotifications::getUrl())->assertOk();
        $this->assertSame('2', MyNotifications::getNavigationBadge());

        Livewire::test(MyNotifications::class)
            ->assertSee('Ofertă acceptată')
            ->assertSee('PG-Q-1')
            ->assertDontSee('Străină')
            ->call('markRead', $own->id)
            ->call('markRead', $foreign->id)
            ->call('remove', $foreign->id);

        $this->assertNotNull($own->fresh()->read_at);
        $this->assertNull($foreign->fresh()->read_at);
        $this->assertSame(1, $this->admin->unreadNotifications()->count());

        Livewire::test(MyNotifications::class)
            ->set('filter', 'unread')
            ->assertDontSee('Ofertă acceptată')
            ->assertSee('A doua')
            ->callAction('markAllRead');
        $this->assertSame(0, $this->admin->unreadNotifications()->count());

        Livewire::test(MyNotifications::class)->call('markUnread', $own->id)->call('remove', $own->id);
        $this->assertNull($own->fresh());

        Livewire::test(MyNotifications::class)->callAction('deleteRead');
        $this->assertSame(0, $this->admin->notifications()->count());
    }

    public function test_notifications_page_requires_the_permission(): void
    {
        $noRights = \App\Models\User::factory()->create(['is_active' => true]);
        $this->actingAs($noRights);

        $this->assertFalse(MyNotifications::canAccess());
        Livewire::test(MyNotifications::class)->assertForbidden();
    }
}
