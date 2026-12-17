<?php

namespace App\Filament\Resources\System\RoleResource\Pages;

use App\Filament\Resources\System\RoleResource;
use App\Filament\Resources\System\Support\PermissionMatrix;
use App\Models\Role;
use App\Support\Permissions;
use Filament\Resources\Pages\CreateRecord;

class CreateRole extends CreateRecord
{
    protected static string $resource = RoleResource::class;

    /** @var array<int, string> */
    protected array $permissions = [];

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Only permissions the actor holds can ever be granted, whatever was submitted.
        $this->permissions = array_values(array_intersect(PermissionMatrix::collect($data), RoleResource::grantable()));

        $data = PermissionMatrix::strip($data);
        $data['guard_name'] = Permissions::GUARD;

        return $data;
    }

    protected function afterCreate(): void
    {
        /** @var Role $role */
        $role = $this->record;

        $role->syncPermissions($this->permissions);

        audit('role.permissions_changed', $role, ['from' => [], 'to' => $this->permissions]);
    }

    protected function getRedirectUrl(): string
    {
        return RoleResource::getUrl('index');
    }
}
