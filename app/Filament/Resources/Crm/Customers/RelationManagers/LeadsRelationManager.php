<?php

namespace App\Filament\Resources\Crm\Customers\RelationManagers;

use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Models\Lead;

class LeadsRelationManager extends LinkedRecordsRelationManager
{
    protected static string $relationship = 'leads';

    protected static ?string $title = 'Solicitări';

    protected static string $permission = 'leads.view';

    protected static array $with = ['stage'];

    protected function columnsDefinition(): array
    {
        return [
            $this->text('reference', 'Referință')->weight('bold'),
            $this->text('title', 'Titlu')->wrap(),
            $this->text('stage.name', 'Etapă')->badge()->color(fn (Lead $record): string => $record->stage?->color ?: 'gray'),
            $this->text('type', 'Tip')->badge(),
            $this->money('estimated_value', 'Valoare'),
            $this->date('created_at', 'Creat'),
        ];
    }

    protected function urlFor($record): string
    {
        return LeadResource::getUrl('view', ['record' => $record]);
    }
}
