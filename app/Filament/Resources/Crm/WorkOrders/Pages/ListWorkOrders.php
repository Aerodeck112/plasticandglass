<?php

namespace App\Filament\Resources\Crm\WorkOrders\Pages;

use App\Filament\Resources\Crm\WorkOrders\WorkOrderResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListWorkOrders extends ListRecords
{
    protected static string $resource = WorkOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Lucrare nouă')];
    }
}
