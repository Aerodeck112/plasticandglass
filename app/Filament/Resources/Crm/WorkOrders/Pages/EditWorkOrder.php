<?php

namespace App\Filament\Resources\Crm\WorkOrders\Pages;

use App\Filament\Resources\Crm\WorkOrders\WorkOrderResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditWorkOrder extends EditRecord
{
    use SyncsWorkOrder;

    protected static string $resource = WorkOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make(), DeleteAction::make()];
    }

    protected function afterSave(): void
    {
        $this->syncWorkOrder();
    }

    protected function getRedirectUrl(): ?string
    {
        return WorkOrderResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    public function getRelationManagers(): array
    {
        return [];
    }
}
