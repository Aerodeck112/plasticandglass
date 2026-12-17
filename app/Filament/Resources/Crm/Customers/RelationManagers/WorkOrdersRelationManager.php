<?php

namespace App\Filament\Resources\Crm\Customers\RelationManagers;

use App\Filament\Resources\Crm\WorkOrders\WorkOrderResource;

class WorkOrdersRelationManager extends LinkedRecordsRelationManager
{
    protected static string $relationship = 'workOrders';

    protected static ?string $title = 'Lucrări';

    protected static string $permission = 'work_orders.view';

    protected static array $with = ['vehicle'];

    protected function columnsDefinition(): array
    {
        return [
            $this->text('number', 'Număr')->weight('bold'),
            $this->text('title', 'Lucrare')->wrap(),
            $this->text('vehicle.label', 'Autovehicul')->placeholder('–'),
            $this->text('status', 'Stare')->badge(),
            $this->money('total_cost', 'Total'),
            $this->date('created_at', 'Deschisă'),
        ];
    }

    protected function urlFor($record): string
    {
        return WorkOrderResource::getUrl('view', ['record' => $record]);
    }
}
