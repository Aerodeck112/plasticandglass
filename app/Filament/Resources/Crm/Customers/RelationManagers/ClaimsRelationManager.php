<?php

namespace App\Filament\Resources\Crm\Customers\RelationManagers;

use App\Filament\Resources\Crm\Claims\ClaimResource;
use App\Models\Claim;

class ClaimsRelationManager extends LinkedRecordsRelationManager
{
    protected static string $relationship = 'claims';

    protected static ?string $title = 'Dosare de daună';

    protected static string $permission = 'claims.view';

    protected static array $with = ['vehicle', 'insurer'];

    protected function columnsDefinition(): array
    {
        return [
            $this->text('number', 'Număr')->weight('bold'),
            $this->text('insurance_type', 'Tip')->badge(),
            $this->text('insurer', 'Asigurător')->state(fn (Claim $record): ?string => $record->insurer_display_name)->placeholder('–'),
            $this->text('vehicle.label', 'Autovehicul')->placeholder('–'),
            $this->text('status', 'Stare')->badge(),
            $this->date('created_at', 'Deschis'),
        ];
    }

    protected function urlFor($record): string
    {
        return ClaimResource::getUrl('view', ['record' => $record]);
    }
}
