<?php

namespace App\Services\System;

use App\Mail\System\UserInvitationMail;
use App\Models\Role;
use App\Models\User;
use App\Support\Permissions;
use DomainException;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Business rules for managing back-office users. Every rule is enforced here (not only hidden in the UI):
 *
 *  - nobody can delete / deactivate themselves,
 *  - the last active super-admin can be neither deleted, deactivated nor demoted,
 *  - only a super-admin manages super-admins or assigns the super-admin role,
 *  - an actor can only hand out roles / permissions that do not exceed their own permissions.
 *
 * Violations throw DomainException with a Romanian message.
 */
class UserAdministration
{
    public function __construct(protected SessionManager $sessions) {}

    // ---------------------------------------------------------------- rules

    /**
     * Whether $actor may edit / deactivate / delete / reset $target at all.
     */
    public function canManage(User $actor, User $target): bool
    {
        if ($actor->isSuperAdmin()) {
            return true;
        }

        if ($target->isSuperAdmin()) {
            return false;
        }

        // The target must not hold anything the actor lacks (no managing "upwards").
        return $this->missingPermissions($actor, $target->getAllPermissions()->pluck('name')->all()) === [];
    }

    public function canAssignRole(User $actor, Role|string $role): bool
    {
        $role = $role instanceof Role ? $role : Role::query()->where('name', $role)->where('guard_name', Permissions::GUARD)->first();

        if (! $role) {
            return false;
        }

        if ($actor->isSuperAdmin()) {
            return true;
        }

        if ($role->name === Role::SUPER_ADMIN) {
            return false;
        }

        return $this->missingPermissions($actor, $role->permissions->pluck('name')->all()) === [];
    }

    /**
     * Role slugs => labels the actor is allowed to assign.
     *
     * @return array<string, string>
     */
    public function assignableRoles(User $actor): array
    {
        return Role::query()
            ->where('guard_name', Permissions::GUARD)
            ->with('permissions')
            ->orderBy('id')
            ->get()
            ->filter(fn (Role $role): bool => $this->canAssignRole($actor, $role))
            ->mapWithKeys(fn (Role $role): array => [$role->name => $role->display_name])
            ->all();
    }

    /**
     * Permission names the actor may grant directly ("configurare individuală").
     *
     * @return array<int, string>
     */
    public function grantablePermissions(User $actor): array
    {
        if ($actor->isSuperAdmin()) {
            return Permissions::all();
        }

        return array_values(array_intersect(Permissions::all(), $actor->getAllPermissions()->pluck('name')->all()));
    }

    public function isLastActiveSuperAdmin(User $user): bool
    {
        if (! $user->isSuperAdmin() || ! $user->is_active) {
            return false;
        }

        return User::query()->active()->role(Role::SUPER_ADMIN)->whereKeyNot($user->getKey())->doesntExist();
    }

    // ---------------------------------------------------------------- operations

    /**
     * Replace the user's roles.
     *
     * @param  array<int, string>  $roles  role slugs
     */
    public function syncRoles(User $actor, User $target, array $roles): void
    {
        $this->assertCanManage($actor, $target);

        $roles = array_values(array_unique(array_filter($roles)));
        $current = $target->getRoleNames()->all();

        foreach (array_diff($roles, $current) as $added) {
            if (! $this->canAssignRole($actor, $added)) {
                throw new DomainException(__('system.users.errors.role_escalation'));
            }
        }

        foreach (array_diff($current, $roles) as $removed) {
            if ($removed === Role::SUPER_ADMIN) {
                if (! $actor->isSuperAdmin()) {
                    throw new DomainException(__('system.users.errors.super_admin_only'));
                }

                if ($this->isLastActiveSuperAdmin($target)) {
                    throw new DomainException(__('system.users.errors.last_super_admin'));
                }
            }
        }

        if (array_diff($roles, $current) === [] && array_diff($current, $roles) === []) {
            return;
        }

        $target->syncRoles($roles);

        audit('user.roles_changed', $target, ['from' => array_values($current), 'to' => $roles]);
    }

    /**
     * Replace the user's direct (individual) permissions.
     *
     * @param  array<int, string>  $permissions
     */
    public function syncDirectPermissions(User $actor, User $target, array $permissions): void
    {
        $this->assertCanManage($actor, $target);

        $permissions = array_values(array_unique(array_intersect($permissions, Permissions::all())));
        $current = $target->getDirectPermissions()->pluck('name')->all();
        $grantable = $this->grantablePermissions($actor);

        if (array_diff(array_diff($permissions, $current), $grantable) !== []) {
            throw new DomainException(__('system.users.errors.permission_escalation'));
        }

        // Direct permissions the actor cannot grant stay untouched (they were not offered in the form).
        $kept = array_diff($current, $grantable);
        $final = array_values(array_unique(array_merge($permissions, $kept)));

        if (array_diff($final, $current) === [] && array_diff($current, $final) === []) {
            return;
        }

        $target->syncPermissions($final);

        audit('user.permissions_changed', $target, ['from' => array_values($current), 'to' => $final]);
    }

    public function deactivate(User $actor, User $target): void
    {
        $this->assertCanManage($actor, $target);

        if ($actor->is($target)) {
            throw new DomainException(__('system.users.errors.self_deactivate'));
        }

        if ($this->isLastActiveSuperAdmin($target)) {
            throw new DomainException(__('system.users.errors.last_super_admin'));
        }

        $target->forceFill(['is_active' => false])->save();
        $this->sessions->revokeAll($target);

        audit('user.deactivated', $target);
    }

    public function activate(User $actor, User $target): void
    {
        $this->assertCanManage($actor, $target);

        $target->forceFill(['is_active' => true])->save();

        audit('user.activated', $target);
    }

    public function delete(User $actor, User $target): void
    {
        $this->assertCanManage($actor, $target);

        if ($actor->is($target)) {
            throw new DomainException(__('system.users.errors.self_delete'));
        }

        if ($this->isLastActiveSuperAdmin($target)) {
            throw new DomainException(__('system.users.errors.last_super_admin'));
        }

        $this->sessions->revokeAll($target);
        $target->delete();
    }

    /**
     * Invalidate the current password, end every session and e-mail a link to choose a new password.
     */
    public function forcePasswordReset(User $actor, User $target): void
    {
        $this->assertCanManage($actor, $target);

        $target->forceFill(['password' => Str::password(40)])->saveQuietly();
        $this->sessions->revokeAll($target);

        $this->sendSetPasswordLink($target, invitation: false);

        audit('user.password_reset_forced', $target);
    }

    /**
     * E-mail the invitation with the "set your password" link.
     */
    public function sendInvitation(User $actor, User $target): void
    {
        $this->assertCanManage($actor, $target);

        $this->sendSetPasswordLink($target, invitation: true);

        audit('user.invited', $target);
    }

    /**
     * Remove the authenticator app + recovery codes so the user can enrol again.
     */
    public function resetMfa(User $actor, User $target): void
    {
        $this->assertCanManage($actor, $target);

        $target->forceFill([
            'app_authentication_secret' => null,
            'app_authentication_recovery_codes' => null,
        ])->saveQuietly();

        $this->sessions->revokeAll($target, exceptCurrent: $actor->is($target));

        audit('user.mfa_reset', $target);
    }

    public function hasMfa(User $user): bool
    {
        return filled($user->getRawOriginal('app_authentication_secret'));
    }

    public function assertCanManage(User $actor, User $target): void
    {
        if (! $this->canManage($actor, $target)) {
            throw new DomainException(
                $target->isSuperAdmin() ? __('system.users.errors.super_admin_only') : __('system.users.errors.cannot_manage'),
            );
        }
    }

    // ---------------------------------------------------------------- internals

    protected function sendSetPasswordLink(User $user, bool $invitation): void
    {
        $token = Password::broker()->createToken($user);
        $url = Filament::getPanel('admin')->getResetPasswordUrl($token, $user);

        Mail::mailer('transactional')->to($user->email)->send(new UserInvitationMail(
            userName: (string) $user->name,
            url: $url,
            invitation: $invitation,
            expiresInMinutes: (int) config('auth.passwords.'.config('auth.defaults.passwords', 'users').'.expire', 60),
        ));
    }

    /**
     * @param  array<int, string>  $permissions
     * @return array<int, string>
     */
    protected function missingPermissions(User $actor, array $permissions): array
    {
        $own = $actor->getAllPermissions()->pluck('name')->all();

        return array_values(array_diff($permissions, $own));
    }
}
