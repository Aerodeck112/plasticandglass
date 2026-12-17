<?php

namespace App\Filament\Resources\Growth\EmailLists\Pages;

use App\Filament\Resources\Growth\EmailLists\EmailListResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageEmailLists extends ManageRecords
{
    protected static string $resource = EmailListResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Listă nouă')];
    }
}
