<?php

namespace App\Filament\Resources\Crm\Vehicles\Pages;

use App\Filament\Resources\Crm\Vehicles\VehicleResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewVehicle extends ViewRecord
{
    protected static string $resource = VehicleResource::class;

    protected function getHeaderActions(): array
    {
        return [EditAction::make()];
    }
}
