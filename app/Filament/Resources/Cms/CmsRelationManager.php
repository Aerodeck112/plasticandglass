<?php

namespace App\Filament\Resources\Cms;

use Filament\Facades\Filament;
use Filament\Resources\RelationManagers\RelationManager;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Relation manager gated by the owning module's permissions: viewing needs "<module>.view", every change
 * (create / edit / delete / reorder of the child rows) needs "<module>.update".
 */
abstract class CmsRelationManager extends RelationManager
{
    protected static string $permissionModule = '';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return static::userCan('view');
    }

    public function getAuthorizationResponse(string $action, ?Model $record = null): Response
    {
        $ability = in_array($action, ['viewAny', 'view'], true) ? 'view' : 'update';

        return static::userCan($ability) ? Response::allow() : Response::deny();
    }

    public static function userCan(string $ability, ?string $module = null): bool
    {
        $user = Filament::auth()->user();

        return $user !== null && $user->can(($module ?? static::$permissionModule).'.'.$ability);
    }
}
