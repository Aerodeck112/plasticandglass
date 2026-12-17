<?php

namespace App\Filament\Resources\Crm\Vehicles\Pages;

use App\Filament\Resources\Crm\Vehicles\VehicleResource;
use Filament\Resources\Pages\ListRecords;

class ListVehicles extends ListRecords
{
    protected static string $resource = VehicleResource::class;

    protected function getHeaderActions(): array
    {
        return [\Filament\Actions\CreateAction::make()->label('Autovehicul nou')];
    }
}
