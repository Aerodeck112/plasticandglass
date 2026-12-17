<?php

namespace App\Filament\Resources\System\RoleResource\Pages;

use App\Filament\Resources\System\RoleResource;
use App\Filament\Resources\System\Support\PermissionMatrix;
use App\Models\Role;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditRole extends EditRecord
{
    protected static string $resource = RoleResource::class;

    /** @var array<int, string> */
    protected array $permissions = [];

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->after(fn (Role $record) => audit('role.deleted', null, ['name' => $record->name, 'label' => $record->label]))];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Role $role */
        $role = $this->getRecord();

        // Only permissions offered in the matrix (those the actor may grant) are loaded; the rest are preserved on save.
        return $data + PermissionMatrix::state(array_values(array_intersect($role->permissions->pluck('name')->all(), RoleResource::grantable())));
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var Role $role */
        $role = $this->getRecord();

        abort_if($role->name === Role::SUPER_ADMIN, 403);

        $grantable = RoleResource::grantable();
        $current = $role->permissions->pluck('name')->all();

        // Ticked permissions the actor may grant + whatever the role already had outside the actor's reach.
        $this->permissions = array_values(array_unique(array_merge(
            array_intersect(PermissionMatrix::collect($data), $grantable),
            array_diff($current, $grantable),
        )));

        $data = PermissionMatrix::strip($data);

        if (RoleResource::isSystemRole($role)) {
            unset($data['name']);
        }

        unset($data['guard_name']);

        return $data;
    }

    protected function afterSave(): void
    {
        /** @var Role $role */
        $role = $this->getRecord();
        $current = $role->permissions->pluck('name')->all();

        if (array_diff($current, $this->permissions) === [] && array_diff($this->permissions, $current) === []) {
            return;
        }

        $role->syncPermissions($this->permissions);

        audit('role.permissions_changed', $role, [
            'added' => array_values(array_diff($this->permissions, $current)),
            'removed' => array_values(array_diff($current, $this->permissions)),
        ]);
    }
}
