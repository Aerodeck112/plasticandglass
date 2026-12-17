<?php

namespace App\Filament\Resources\Crm\Shared;

use App\Models\User;
use App\Services\Crm\AttachmentAccess;
use Filament\Facades\Filament;
use Filament\Resources\RelationManagers\RelationManager;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Base for the shared CRM relation managers (tasks, notes, communications): reading requires `<owner module>.view`,
 * every write requires `<owner module>.update`. Editable on view pages as well.
 */
abstract class OwnedRelationManager extends RelationManager
{
    public function isReadOnly(): bool
    {
        return false;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return AttachmentAccess::canViewOwner(Filament::auth()->user(), $ownerRecord);
    }

    public function getAuthorizationResponse(string $action, ?Model $record = null): Response
    {
        $user = Filament::auth()->user();
        $owner = $this->getOwnerRecord();

        $allowed = in_array($action, ['viewAny', 'view'], true)
            ? AttachmentAccess::canViewOwner($user, $owner)
            : AttachmentAccess::canManage($user, $owner);

        return $allowed ? Response::allow() : Response::deny();
    }

    /** @return array<int, string> */
    protected static function userOptions(): array
    {
        return User::query()->active()->orderBy('name')->pluck('name', 'id')->all();
    }
}
