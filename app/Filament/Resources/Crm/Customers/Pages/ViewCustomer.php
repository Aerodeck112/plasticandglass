<?php

namespace App\Filament\Resources\Crm\Customers\Pages;

use App\Filament\Resources\Crm\Customers\CustomerResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewCustomer extends ViewRecord
{
    protected static string $resource = CustomerResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->display_name;
    }

    protected function getHeaderActions(): array
    {
        return [EditAction::make()];
    }
}
