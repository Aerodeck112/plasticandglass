<?php

namespace App\Filament\Resources\Growth\Concerns;

use Filament\Facades\Filament;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Maps every Filament resource ability of the "Creștere" group to the `module.action` permission catalogue.
 * All `can*()` checks of a Filament 5 resource funnel through getAuthorizationResponse().
 */
trait GrowthAuthorization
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

    /** `userCan('approve')` → `<module>.approve`. */
    public static function userCan(string $action): bool
    {
        return (bool) Filament::auth()->user()?->can(static::permissionModule().'.'.$action);
    }
}
