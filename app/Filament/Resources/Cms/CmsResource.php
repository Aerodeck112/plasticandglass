<?php

namespace App\Filament\Resources\Cms;

use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Base class of every CMS resource: maps Filament's authorisation actions onto the `module.action` permissions
 * (App\Support\Permissions). `super-admin` passes through Gate::before.
 */
abstract class CmsResource extends Resource
{
    use \App\Support\Filament\SentenceCaseLabels;

    /** Permission module, e.g. "pages" → pages.view / pages.create / pages.update / pages.delete. */
    protected static string $permissionModule = '';

    protected static string|UnitEnum|null $navigationGroup = 'Conținut';

    public static function getPermissionModule(): string
    {
        return static::$permissionModule;
    }

    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $action = $action instanceof UnitEnum ? $action->name : $action;

        $ability = match ($action) {
            'viewAny', 'view' => 'view',
            'create', 'replicate' => 'create',
            'update', 'reorder' => 'update',
            'delete', 'deleteAny', 'forceDelete', 'forceDeleteAny', 'restore', 'restoreAny' => 'delete',
            default => null,
        };

        return $ability !== null && static::userCan($ability) ? Response::allow() : Response::deny();
    }

    /**
     * Whether the signed-in user holds "<module>.<ability>" for this resource's module (or another module).
     */
    public static function userCan(string $ability, ?string $module = null): bool
    {
        $user = Filament::auth()->user();

        return $user !== null && $user->can(($module ?? static::$permissionModule).'.'.$ability);
    }
}
