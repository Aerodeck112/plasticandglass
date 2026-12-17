<?php

namespace Tests\Feature\System;

use App\Filament\Pages\System\MySessions;
use App\Filament\Resources\System\UserResource;
use App\Filament\Resources\System\UserResource\Pages\CreateUser;
use App\Filament\Resources\System\UserResource\Pages\EditUser;
use App\Filament\Resources\System\UserResource\Pages\ListUsers;
use App\Filament\Resources\System\UserResource\Pages\ManageUserSessions;
use App\Mail\System\UserInvitationMail;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\System\SessionManager;
use App\Services\System\UserAdministration;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;

class UserManagementTest extends SystemTestCase
{
    protected function addSession(User $user, string $ip = '203.0.113.7', string $agent = 'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0 Safari/537.36'): string
    {
        $id = Str::random(40);

        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $user->id, 'ip_address' => $ip, 'user_agent' => $agent,
            'payload' => base64_encode(serialize([])), 'last_activity' => now()->timestamp,
        ]);

        return $id;
    }

    protected function admin(): UserAdministration
    {
        return app(UserAdministration::class);
    }

    // ------------------------------------------------------------ access

    public function test_list_renders_for_user_managers_and_is_forbidden_otherwise(): void
    {
        $this->actingAs($this->admin);
        $this->get(UserResource::getUrl('index'))->assertOk();
        Livewire::test(ListUsers::class)->assertOk()->assertCanSeeTableRecords([$this->admin, $this->limited]);

        $this->actingAs($this->limited);
        $this->assertFalse(UserResource::canViewAny());
        $this->get(UserResource::getUrl('index'))->assertForbidden();
        $this->get(UserResource::getUrl('create'))->assertForbidden();
        $this->get(UserResource::getUrl('edit', ['record' => $this->admin]))->assertForbidden();
    }

    public function test_view_only_role_can_list_but_not_create_or_edit(): void
    {
        $manager = $this->userWithRole('service-manager'); // users.view only
        $this->actingAs($manager);

        $this->get(UserResource::getUrl('index'))->assertOk();
        $this->assertFalse(UserResource::canCreate());
        $this->assertFalse(UserResource::canEdit($this->limited));
        $this->get(UserResource::getUrl('create'))->assertForbidden();
        $this->get(UserResource::getUrl('edit', ['record' => $this->limited]))->assertForbidden();
    }

    // ------------------------------------------------------------ create / invite

    public function test_create_user_assigns_roles_and_sends_the_invitation(): void
    {
        $this->actingAs($this->admin);
        Mail::fake();

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Ana Popescu',
                'email' => 'ana@example.test',
                'role_names' => ['reception'],
                'send_invitation' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::query()->where('email', 'ana@example.test')->firstOrFail();
        $this->assertTrue($user->is_active);
        $this->assertTrue($user->hasRole('reception'));
        $this->assertNotEmpty($user->password);

        Mail::assertSent(UserInvitationMail::class, fn (UserInvitationMail $mail): bool => $mail->hasTo('ana@example.test'));
        $this->assertTrue(AuditLog::query()->where('action', 'user.invited')->exists());
        $this->assertTrue(AuditLog::query()->where('action', 'user.roles_changed')->exists());
    }

    public function test_invitation_mail_contains_a_working_set_password_link(): void
    {
        $this->actingAs($this->admin);
        Mail::fake();
        $user = $this->userWithRole('reception');

        $this->admin()->sendInvitation($this->admin, $user);

        Mail::assertSent(UserInvitationMail::class, function (UserInvitationMail $mail) use ($user): bool {
            $html = $mail->render();
            $this->assertStringContainsString('Setează parola', $html);
            $this->assertStringContainsString('/admin/password-reset/reset', $html);
            $this->assertStringContainsString(urlencode($user->email), $html);

            return true;
        });
    }

    public function test_create_validates_required_fields_unique_email_and_password_policy(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => '', 'email' => $this->limited->email, 'role_names' => [], 'password' => 'scurt'])
            ->call('create')
            ->assertHasFormErrors(['name', 'email', 'role_names', 'password']);
    }

    public function test_admin_cannot_create_a_super_admin(): void
    {
        $this->actingAs($this->admin);
        Mail::fake();

        // The role is not even offered…
        $this->assertArrayNotHasKey('super-admin', $this->admin()->assignableRoles($this->admin));
        $this->assertArrayHasKey('super-admin', $this->admin()->assignableRoles($this->superAdmin));

        // …and a forged request is refused before anything is stored.
        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Rău', 'email' => 'rau@example.test', 'role_names' => ['reception']])
            ->set('data.role_names', ['super-admin'])
            ->call('create');

        $this->assertFalse(User::query()->where('email', 'rau@example.test')->exists());
    }

    // ------------------------------------------------------------ hierarchy rules

    public function test_role_escalation_is_refused(): void
    {
        $manager = $this->userWithRole('service-manager');
        $manager->givePermissionTo(['users.update', 'users.create']);
        $target = $this->userWithRole('reception');

        $this->assertFalse($this->admin()->canAssignRole($manager, 'admin'));
        $this->assertFalse($this->admin()->canAssignRole($manager, 'super-admin'));

        try {
            $this->admin()->syncRoles($manager, $target, ['admin']);
            $this->fail('Escalation was allowed.');
        } catch (DomainException $e) {
            $this->assertSame(__('system.users.errors.role_escalation'), $e->getMessage());
        }

        $this->assertFalse($target->fresh()->hasRole('admin'));

        // The admin cannot hand out super-admin either.
        $this->expectException(DomainException::class);
        $this->admin()->syncRoles($this->admin, $target, ['super-admin']);
    }

    public function test_direct_permission_escalation_is_refused(): void
    {
        $manager = $this->userWithRole('service-manager');
        $manager->givePermissionTo('users.update');
        $target = $this->userWithRole('reception');

        $this->admin()->syncDirectPermissions($manager, $target, ['leads.delete']); // manager holds it
        $this->assertTrue($target->fresh()->hasDirectPermission('leads.delete'));

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(__('system.users.errors.permission_escalation'));
        $this->admin()->syncDirectPermissions($manager, $target, ['settings.manage']);
    }

    public function test_only_super_admin_manages_super_admins(): void
    {
        $this->assertFalse($this->admin()->canManage($this->admin, $this->superAdmin));
        $this->assertTrue($this->admin()->canManage($this->superAdmin, $this->admin));

        foreach (['deactivate', 'delete', 'forcePasswordReset', 'resetMfa'] as $operation) {
            try {
                $this->admin()->{$operation}($this->admin, $this->superAdmin);
                $this->fail($operation.' was allowed.');
            } catch (DomainException $e) {
                $this->assertSame(__('system.users.errors.super_admin_only'), $e->getMessage());
            }
        }

        $this->actingAs($this->admin);
        $this->assertFalse(UserResource::canEdit($this->superAdmin));
        $this->get(UserResource::getUrl('edit', ['record' => $this->superAdmin]))->assertForbidden();
    }

    public function test_nobody_can_delete_or_deactivate_themselves(): void
    {
        $second = $this->userWithRole('super-admin');

        foreach (['delete' => 'self_delete', 'deactivate' => 'self_deactivate'] as $operation => $key) {
            try {
                $this->admin()->{$operation}($this->superAdmin, $this->superAdmin);
                $this->fail($operation.' on self was allowed.');
            } catch (DomainException $e) {
                $this->assertSame(__('system.users.errors.'.$key), $e->getMessage());
            }
        }

        $this->assertTrue($this->superAdmin->fresh()->is_active);
        $this->assertNotNull($second->fresh());

        $this->actingAs($this->superAdmin);
        $this->assertFalse(UserResource::canDelete($this->superAdmin));
        Livewire::test(ListUsers::class)
            ->assertTableActionHidden('delete', $this->superAdmin)
            ->assertTableActionHidden('deactivate', $this->superAdmin)
            ->assertTableActionVisible('delete', $second);
    }

    public function test_last_active_super_admin_cannot_be_deleted_deactivated_or_demoted(): void
    {
        $second = $this->userWithRole('super-admin');

        // With two super-admins, one may deactivate the other…
        $this->admin()->deactivate($second, $this->superAdmin);
        $this->assertFalse($this->superAdmin->fresh()->is_active);

        // …but then $second is the last active one. A (now inactive) super-admin actor must not remove it.
        $actor = $this->superAdmin->fresh();
        $this->assertTrue($this->admin()->isLastActiveSuperAdmin($second));

        foreach (['delete', 'deactivate'] as $operation) {
            try {
                $this->admin()->{$operation}($actor, $second);
                $this->fail($operation.' of the last super-admin was allowed.');
            } catch (DomainException $e) {
                $this->assertSame(__('system.users.errors.last_super_admin'), $e->getMessage());
            }
        }

        try {
            $this->admin()->syncRoles($second, $second, ['admin']);
            $this->fail('Demotion of the last super-admin was allowed.');
        } catch (DomainException $e) {
            $this->assertSame(__('system.users.errors.last_super_admin'), $e->getMessage());
        }

        $this->assertTrue($second->fresh()->hasRole('super-admin'));
        $this->assertTrue($second->fresh()->is_active);
    }

    // ------------------------------------------------------------ edit / actions through the UI

    public function test_edit_updates_profile_and_roles_and_never_prefills_the_password(): void
    {
        $this->actingAs($this->admin);
        $target = $this->userWithRole('reception');

        Livewire::test(EditUser::class, ['record' => $target->getRouteKey()])
            ->assertOk()
            ->assertFormSet(['name' => $target->name, 'role_names' => ['reception']])
            ->assertSet('data.password', null)
            ->fillForm(['name' => 'Nume Nou', 'role_names' => ['reception', 'marketing']])
            ->call('save')
            ->assertHasNoFormErrors();

        $target->refresh();
        $this->assertSame('Nume Nou', $target->name);
        $this->assertTrue($target->hasAllRoles(['reception', 'marketing']));
    }

    public function test_changing_a_password_from_the_edit_form_revokes_the_users_sessions(): void
    {
        $this->actingAs($this->admin);
        $target = $this->userWithRole('reception');
        $this->addSession($target);

        Livewire::test(EditUser::class, ['record' => $target->getRouteKey()])
            ->fillForm(['password' => 'O-Parola-Noua-2026!'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(Hash::check('O-Parola-Noua-2026!', $target->fresh()->password));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $target->id)->count());
        $this->assertTrue(AuditLog::query()->where('action', 'user.password_changed_by_admin')->exists());
    }

    public function test_forged_edit_cannot_grant_super_admin(): void
    {
        $this->actingAs($this->admin);
        $target = $this->userWithRole('reception');

        Livewire::test(EditUser::class, ['record' => $target->getRouteKey()])
            ->set('data.role_names', ['super-admin'])
            ->set('data.name', 'Schimbat')
            ->call('save');

        $target->refresh();
        $this->assertFalse($target->hasRole('super-admin'));
        $this->assertNotSame('Schimbat', $target->name);
    }

    public function test_deactivate_action_blocks_login_and_kills_sessions_and_activate_restores(): void
    {
        $this->actingAs($this->admin);
        $target = $this->userWithRole('reception');
        $this->addSession($target);
        $this->addSession($target, '198.51.100.2');
        $oldRemember = $target->remember_token;

        Livewire::test(ListUsers::class)->callTableAction('deactivate', $target);

        $target->refresh();
        $this->assertFalse($target->is_active);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $target->id)->count());
        $this->assertNotSame($oldRemember, $target->remember_token);
        $this->assertFalse($target->canAccessPanel(\Filament\Facades\Filament::getPanel('admin')));
        $this->assertTrue(AuditLog::query()->where('action', 'user.deactivated')->exists());

        Livewire::test(ListUsers::class)->callTableAction('activate', $target);
        $this->assertTrue($target->fresh()->is_active);
    }

    public function test_delete_action_removes_the_user(): void
    {
        $this->actingAs($this->admin);
        $target = $this->userWithRole('reception');

        Livewire::test(ListUsers::class)->callTableAction('delete', $target);

        $this->assertNull(User::query()->find($target->id));
    }

    public function test_force_password_reset_invalidates_password_sessions_and_mails_a_link(): void
    {
        $this->actingAs($this->admin);
        Mail::fake();
        $target = $this->userWithRole('reception', ['password' => Hash::make('Parola-Veche-123!')]);
        $this->addSession($target);

        Livewire::test(ListUsers::class)->callTableAction('forcePasswordReset', $target);

        $this->assertFalse(Hash::check('Parola-Veche-123!', $target->fresh()->password));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $target->id)->count());
        Mail::assertSent(UserInvitationMail::class, fn (UserInvitationMail $mail): bool => $mail->hasTo($target->email));
        $this->assertTrue(AuditLog::query()->where('action', 'user.password_reset_forced')->exists());
    }

    public function test_mfa_status_is_shown_and_reset_is_audited(): void
    {
        $this->actingAs($this->admin);
        $target = $this->userWithRole('reception');
        $plain = $this->userWithRole('reception');
        $target->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP', 'app_authentication_recovery_codes' => ['a', 'b']])->save();

        $this->assertTrue($this->admin()->hasMfa($target->fresh()));
        $this->assertFalse($this->admin()->hasMfa($plain));

        Livewire::test(ListUsers::class)
            ->assertTableActionVisible('resetMfa', $target)
            ->assertTableActionHidden('resetMfa', $plain)
            ->callTableAction('resetMfa', $target);

        $this->assertFalse($this->admin()->hasMfa($target->fresh()));
        $log = AuditLog::query()->where('action', 'user.mfa_reset')->first();
        $this->assertNotNull($log);
        $this->assertSame($this->admin->id, $log->user_id);
    }

    // ------------------------------------------------------------ sessions

    public function test_admin_sees_and_revokes_sessions_of_a_user(): void
    {
        config(['session.driver' => 'database']);
        $this->actingAs($this->admin);
        $target = $this->userWithRole('reception');
        $first = $this->addSession($target, '203.0.113.7');
        $second = $this->addSession($target, '198.51.100.2', 'Mozilla/5.0 (iPhone) Safari/604.1');
        $foreign = $this->addSession($this->limited);
        $sessions = app(SessionManager::class);

        $page = Livewire::test(ManageUserSessions::class, ['record' => $target->getRouteKey()])
            ->assertOk()
            ->assertSee('203.0.113.7')
            ->assertSee('198.51.100.2')
            ->assertSee('Chrome · Windows')
            ->assertDontSee($first); // raw session ids never reach the browser

        // A key of another user's session does nothing.
        $page->call('revoke', $sessions->publicKey($foreign));
        $this->assertSame(1, DB::table('sessions')->where('id', $foreign)->count());

        $page->call('revoke', $sessions->publicKey($first));
        $this->assertSame(0, DB::table('sessions')->where('id', $first)->count());
        $this->assertSame(1, DB::table('sessions')->where('id', $second)->count());
        $this->assertTrue(AuditLog::query()->where('action', 'user.session_revoked')->exists());

        $page->call('revokeAll');
        $this->assertSame(0, DB::table('sessions')->where('user_id', $target->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('id', $foreign)->count());
    }

    public function test_sessions_page_is_forbidden_without_rights_or_for_super_admin_targets(): void
    {
        $this->actingAs($this->limited);
        Livewire::test(ManageUserSessions::class, ['record' => $this->admin->getRouteKey()])->assertForbidden();

        $this->actingAs($this->admin);
        Livewire::test(ManageUserSessions::class, ['record' => $this->superAdmin->getRouteKey()])->assertForbidden();
    }

    public function test_every_user_manages_only_their_own_sessions(): void
    {
        config(['session.driver' => 'database']);
        $this->actingAs($this->limited);
        $own = $this->addSession($this->limited, '203.0.113.50');
        $other = $this->addSession($this->admin, '203.0.113.99');
        $sessions = app(SessionManager::class);

        $this->get(MySessions::getUrl())->assertOk();

        Livewire::test(MySessions::class)
            ->assertSee('203.0.113.50')
            ->assertDontSee('203.0.113.99')
            ->call('revoke', $sessions->publicKey($other))
            ->call('revoke', $sessions->publicKey($own));

        $this->assertSame(1, DB::table('sessions')->where('id', $other)->count());
        $this->assertSame(0, DB::table('sessions')->where('id', $own)->count());

        $this->addSession($this->limited);
        Livewire::test(MySessions::class)->call('revokeAll');
        $this->assertSame(0, DB::table('sessions')->where('user_id', $this->limited->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('id', $other)->count());
    }
}
