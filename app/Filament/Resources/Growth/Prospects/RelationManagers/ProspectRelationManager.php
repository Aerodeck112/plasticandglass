<?php

namespace App\Filament\Resources\Growth\Prospects\RelationManagers;

use Filament\Facades\Filament;
use Filament\Resources\RelationManagers\RelationManager;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Base of the prospect relation managers: reading needs `prospects.view`, every write needs `prospects.update`.
 */
abstract class ProspectRelationManager extends RelationManager
{
    public function isReadOnly(): bool
    {
        return false;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) Filament::auth()->user()?->can('prospects.view');
    }

    public function getAuthorizationResponse(string $action, ?Model $record = null): Response
    {
        $permission = in_array($action, ['viewAny', 'view'], true) ? 'prospects.view' : 'prospects.update';

        return Filament::auth()->user()?->can($permission) ? Response::allow() : Response::deny();
    }
}
