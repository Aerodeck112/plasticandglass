<?php

namespace App\Filament\Resources\Crm\Customers\RelationManagers;

use App\Filament\Resources\Crm\Quotes\QuoteResource;

class QuotesRelationManager extends LinkedRecordsRelationManager
{
    protected static string $relationship = 'quotes';

    protected static ?string $title = 'Oferte';

    protected static string $permission = 'quotes.view';

    protected function columnsDefinition(): array
    {
        return [
            $this->text('number', 'Număr')->weight('bold'),
            $this->text('title', 'Titlu')->placeholder('–')->wrap(),
            $this->text('status', 'Stare')->badge(),
            $this->money('total', 'Total (cu TVA)'),
            $this->date('valid_until', 'Valabilă până la'),
            $this->date('created_at', 'Creată'),
        ];
    }

    protected function urlFor($record): string
    {
        return QuoteResource::getUrl('view', ['record' => $record]);
    }
}
