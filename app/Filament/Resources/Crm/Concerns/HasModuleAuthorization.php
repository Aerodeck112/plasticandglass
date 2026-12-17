<?php

namespace App\Filament\Resources\Crm\Concerns;

use Filament\Facades\Filament;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Maps every Filament resource ability to the `module.action` permission catalogue (App\Support\Permissions).
 * All resource `can*()` / `get*AuthorizationResponse()` methods funnel through getAuthorizationResponse().
 */
trait HasModuleAuthorization
{
    abstract public static function permissionModule(): string;

    public static function permissionFor(string $ability): ?string
    {
        $action = match ($ability) {
            'viewAny', 'view' => 'view',
            'create', 'replicate' => 'create',
            'update', 'reorder' => 'update',
            'delete', 'deleteAny', 'forceDelete', 'forceDeleteAny', 'restore', 'restoreAny' => 'delete',
            default => null,
        };

        return $action ? static::permissionModule().'.'.$action : null;
    }

    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $ability = $action instanceof UnitEnum ? $action->name : $action;
        $permission = static::permissionFor($ability);
        $user = Filament::auth()->user();

        return $permission && $user && $user->can($permission) ? Response::allow() : Response::deny();
    }

    public static function userCan(string $action): bool
    {
        return (bool) Filament::auth()->user()?->can(static::permissionModule().'.'.$action);
    }
}
