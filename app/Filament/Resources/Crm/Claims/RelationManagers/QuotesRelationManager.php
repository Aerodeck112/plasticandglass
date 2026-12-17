<?php

namespace App\Filament\Resources\Crm\Claims\RelationManagers;

use App\Filament\Resources\Crm\Customers\RelationManagers\QuotesRelationManager as Base;

/** Estimates (devize) linked to the claim. */
class QuotesRelationManager extends Base
{
    protected static ?string $title = 'Devize / oferte';
}
