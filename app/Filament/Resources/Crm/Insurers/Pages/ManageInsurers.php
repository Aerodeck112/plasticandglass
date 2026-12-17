<?php

namespace App\Filament\Resources\Crm\Insurers\Pages;

use App\Filament\Resources\Crm\Insurers\InsurerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageInsurers extends ManageRecords
{
    protected static string $resource = InsurerResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Asigurător nou')];
    }
}
