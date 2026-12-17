<?php

namespace App\Filament\Resources\Crm\Claims\Pages;

use App\Filament\Resources\Crm\Claims\ClaimResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListClaims extends ListRecords
{
    protected static string $resource = ClaimResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Dosar nou')];
    }
}
