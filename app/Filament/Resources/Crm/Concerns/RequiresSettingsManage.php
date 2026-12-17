<?php

namespace App\Filament\Resources\Crm\Concerns;

use Filament\Facades\Filament;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Configuration lists (pipeline stages, insurers, claim document types) are managed by users with `settings.manage`.
 */
trait RequiresSettingsManage
{
    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        return Filament::auth()->user()?->can('settings.manage') ? Response::allow() : Response::deny();
    }
}
