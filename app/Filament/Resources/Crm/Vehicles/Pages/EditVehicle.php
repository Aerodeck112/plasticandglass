<?php

namespace App\Filament\Resources\Crm\Vehicles\Pages;

use App\Filament\Resources\Crm\Vehicles\VehicleResource;
use Filament\Resources\Pages\EditRecord;

class EditVehicle extends EditRecord
{
    protected static string $resource = VehicleResource::class;

    protected function getHeaderActions(): array
    {
        return [\Filament\Actions\ViewAction::make(), \Filament\Actions\DeleteAction::make(), \Filament\Actions\RestoreAction::make()];
    }

    public function getRelationManagers(): array
    {
        return [];
    }
}
