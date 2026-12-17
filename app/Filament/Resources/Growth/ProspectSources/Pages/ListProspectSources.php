<?php

namespace App\Filament\Resources\Growth\ProspectSources\Pages;

use App\Filament\Resources\Growth\ProspectSources\ProspectSourceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProspectSources extends ListRecords
{
    protected static string $resource = ProspectSourceResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Sursă nouă')];
    }
}
