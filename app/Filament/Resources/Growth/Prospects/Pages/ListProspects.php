<?php

namespace App\Filament\Resources\Growth\Prospects\Pages;

use App\Filament\Resources\Growth\Prospects\ProspectResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProspects extends ListRecords
{
    protected static string $resource = ProspectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Prospect nou'),
            Action::make('import')->label('Importă CSV')->icon('heroicon-o-arrow-up-tray')->color('gray')
                ->visible(fn (): bool => ProspectResource::userCan('create'))
                ->url(fn (): string => ProspectResource::getUrl('import')),
        ];
    }
}
