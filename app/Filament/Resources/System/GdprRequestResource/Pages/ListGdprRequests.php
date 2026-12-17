<?php

namespace App\Filament\Resources\System\GdprRequestResource\Pages;

use App\Filament\Resources\System\GdprRequestResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListGdprRequests extends ListRecords
{
    protected static string $resource = GdprRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Înregistrează o solicitare')];
    }
}
