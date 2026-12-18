<?php

namespace App\Filament\Resources\System;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Base of the "Sistem" resources: maps Filament's authorisation actions to `module.action` permissions
 * (App\Support\Permissions) and lets a resource add per-record rules through `recordAllows()`.
 * `super-admin` passes the permission part through Gate::before, never the record rules.
 */
abstract class SystemResource extends Resource
{
    use \App\Support\Filament\SentenceCaseLabels;

    protected static string $permissionModule = '';

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    /** Abilities that never exist for the resource (e.g. read-only logs): 'create', 'update', 'delete'. */
    protected static array $disabledAbilities = [];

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

        if ($ability === null || in_array($ability, static::$disabledAbilities, true) || ! static::userCan($ability)) {
            return Response::deny();
        }

        if ($record !== null && ! static::recordAllows($ability, $record)) {
            return Response::deny();
        }

        return Response::allow();
    }

    /**
     * Extra, record-specific rule (hierarchy, system records …). Applies to everybody, super-admin included.
     */
    protected static function recordAllows(string $ability, Model $record): bool
    {
        return true;
    }

    public static function userCan(string $ability, ?string $module = null): bool
    {
        $user = static::actor();

        return $user !== null && $user->can(($module ?? static::$permissionModule).'.'.$ability);
    }

    public static function actor(): ?User
    {
        $user = Filament::auth()->user();

        return $user instanceof User ? $user : null;
    }
}
