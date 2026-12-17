<?php

namespace App\Filament\Resources\System\UserResource\Pages;

use App\Filament\Resources\System\Support\PermissionMatrix;
use App\Filament\Resources\System\UserResource;
use App\Models\User;
use App\Services\System\SessionManager;
use App\Services\System\UserAdministration;
use DomainException;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected bool $passwordChanged = false;

    protected function getHeaderActions(): array
    {
        $actions = [];

        foreach (UserResource::managementActions(UserResource::getUrl('index')) as $action) {
            $actions[] = $action->record($this->getRecord());
        }

        return [ActionGroup::make($actions)->label('Acțiuni')->button()->color('gray')];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var User $user */
        $user = $this->getRecord();

        unset($data['password']);

        $data['role_names'] = $user->getRoleNames()->all();

        $actor = UserResource::actor();
        $grantable = $actor ? app(UserAdministration::class)->grantablePermissions($actor) : [];

        // Only permissions offered in the form are loaded; direct permissions outside the actor's reach are preserved on save.
        return $data + PermissionMatrix::state(array_values(array_intersect($user->getDirectPermissions()->pluck('name')->all(), $grantable)), 'direct_');
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var User $user */
        $user = $this->getRecord();
        $actor = UserResource::actor();
        $admin = app(UserAdministration::class);

        // Roles / permissions first: if a rule is violated nothing at all is saved.
        try {
            $admin->assertCanManage($actor, $user);
            $admin->syncRoles($actor, $user, array_values((array) ($data['role_names'] ?? [])));
            $admin->syncDirectPermissions($actor, $user, PermissionMatrix::collect($data, 'direct_'));
        } catch (DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            $this->halt();
        }

        $data = PermissionMatrix::strip($data, 'direct_');
        unset($data['role_names'], $data['send_invitation'], $data['is_active']);

        $this->passwordChanged = filled($data['password'] ?? null);

        return $data;
    }

    protected function afterSave(): void
    {
        if (! $this->passwordChanged) {
            return;
        }

        /** @var User $user */
        $user = $this->getRecord();
        $actor = UserResource::actor();

        audit('user.password_changed_by_admin', $user);

        // Other devices are signed out; the administrator's own current session survives when editing themselves.
        app(SessionManager::class)->revokeAll($user, exceptCurrent: (bool) $actor?->is($user));

        if ($actor?->is($user) && request()->hasSession()) {
            request()->session()->put(['password_hash_'.auth()->getDefaultDriver() => $user->getAuthPassword()]);
        }

        $this->data['password'] = null;
    }
}
