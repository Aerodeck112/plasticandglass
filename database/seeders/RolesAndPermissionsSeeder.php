<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Support\Permissions;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates the permission catalogue and the default roles (see App\Support\Permissions).
 *
 * Idempotent and safe to re-run from the installer / updater:
 *  - missing permissions and roles are created, labels are refreshed;
 *  - a NEW role receives its full default permission set;
 *  - an EXISTING role only receives permissions that were newly created by this run, so manual
 *    adjustments made by an administrator are preserved;
 *  - `super-admin` always holds every permission (and additionally bypasses checks via Gate::before).
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        $existing = Permission::query()->where('guard_name', Permissions::GUARD)->pluck('name')->all();
        $newPermissions = array_values(array_diff(Permissions::all(), $existing));

        foreach ($newPermissions as $name) {
            Permission::query()->create(['name' => $name, 'guard_name' => Permissions::GUARD]);
        }

        $registrar->forgetCachedPermissions();

        foreach (Permissions::roleMatrix() as $name => $permissions) {
            $role = Role::query()->where('name', $name)->where('guard_name', Permissions::GUARD)->first();
            $isNew = $role === null;

            $role ??= Role::query()->create(['name' => $name, 'guard_name' => Permissions::GUARD]);
            $role->forceFill(['label' => Permissions::ROLES[$name] ?? $name])->save();

            if ($name === Role::SUPER_ADMIN) {
                $role->syncPermissions(Permissions::all());
            } elseif ($isNew) {
                $role->syncPermissions($permissions);
            } else {
                $toAdd = array_values(array_intersect($permissions, $newPermissions));

                if ($toAdd !== []) {
                    $role->givePermissionTo($toAdd);
                }
            }
        }

        $registrar->forgetCachedPermissions();
    }
}
