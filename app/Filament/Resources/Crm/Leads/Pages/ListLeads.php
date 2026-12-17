<?php

namespace App\Filament\Resources\Crm\Leads\Pages;

use App\Filament\Pages\Crm\LeadKanban;
use App\Filament\Resources\Crm\Leads\LeadResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListLeads extends ListRecords
{
    protected static string $resource = LeadResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('kanban')->label('Vizualizare Kanban')->icon('heroicon-o-view-columns')->color('gray')
                ->url(LeadKanban::getUrl()),
            CreateAction::make()->label('Lead nou'),
        ];
    }
}
