<?php

namespace App\Filament\Resources\System\UserResource\Pages;

use App\Filament\Resources\System\Support\PermissionMatrix;
use App\Filament\Resources\System\UserResource;
use App\Models\User;
use App\Services\System\UserAdministration;
use DomainException;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Str;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    /** @var array<int, string> */
    protected array $roleNames = [];

    /** @var array<int, string> */
    protected array $directPermissions = [];

    protected bool $sendInvitation = false;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $actor = UserResource::actor();
        $admin = app(UserAdministration::class);

        $this->roleNames = array_values((array) ($data['role_names'] ?? []));
        $this->directPermissions = PermissionMatrix::collect($data, 'direct_');
        $this->sendInvitation = (bool) ($this->data['send_invitation'] ?? false);

        // Refuse BEFORE anything is stored: no role / permission above the actor's own level.
        foreach ($this->roleNames as $role) {
            if (! $actor || ! $admin->canAssignRole($actor, $role)) {
                $this->refuse(__('system.users.errors.role_escalation'));
            }
        }

        if (! $actor || array_diff($this->directPermissions, $admin->grantablePermissions($actor)) !== []) {
            $this->refuse(__('system.users.errors.permission_escalation'));
        }

        $data = PermissionMatrix::strip($data, 'direct_');
        unset($data['role_names'], $data['send_invitation']);

        if (blank($data['password'] ?? null)) {
            // Unusable random password: the user chooses one through the invitation link.
            $data['password'] = Str::password(40);
            $this->sendInvitation = true;
        }

        $data['is_active'] = true;

        return $data;
    }

    protected function afterCreate(): void
    {
        /** @var User $user */
        $user = $this->record;
        $actor = UserResource::actor();
        $admin = app(UserAdministration::class);

        try {
            $admin->syncRoles($actor, $user, $this->roleNames);
            $admin->syncDirectPermissions($actor, $user, $this->directPermissions);

            if ($this->sendInvitation) {
                $admin->sendInvitation($actor, $user);
            }
        } catch (DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
        } catch (\Throwable $e) {
            report($e);

            Notification::make()->warning()->persistent()
                ->title('Utilizatorul a fost creat, dar invitația nu a putut fi trimisă.')
                ->body('Verificați setările de e-mail și folosiți acțiunea „Trimite invitația”.')
                ->send();
        }
    }

    protected function refuse(string $message): never
    {
        Notification::make()->danger()->title($message)->send();

        $this->halt();
    }

    protected function getRedirectUrl(): string
    {
        return UserResource::getUrl('index');
    }
}
