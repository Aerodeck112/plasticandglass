<?php

namespace App\Filament\Resources\Crm\WorkOrders\Pages;

use App\Filament\Resources\Crm\WorkOrders\WorkOrderResource;
use Filament\Resources\Pages\CreateRecord;

class CreateWorkOrder extends CreateRecord
{
    use SyncsWorkOrder;

    protected static string $resource = WorkOrderResource::class;

    protected function afterCreate(): void
    {
        $this->syncWorkOrder();
    }

    protected function getRedirectUrl(): string
    {
        return WorkOrderResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
