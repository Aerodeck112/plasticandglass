<?php

namespace App\Filament\Resources\Crm\Customers\Pages;

use App\Filament\Resources\Crm\Customers\CustomerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCustomers extends ListRecords
{
    protected static string $resource = CustomerResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Client nou')];
    }
}
