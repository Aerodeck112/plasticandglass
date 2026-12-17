<?php

namespace App\Filament\Resources\Crm\Vehicles\Pages;

use App\Filament\Resources\Crm\Vehicles\VehicleResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditVehicle extends EditRecord
{
    protected static string $resource = VehicleResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make(), DeleteAction::make(), RestoreAction::make()];
    }

    public function getRelationManagers(): array
    {
        return [];
    }
}
