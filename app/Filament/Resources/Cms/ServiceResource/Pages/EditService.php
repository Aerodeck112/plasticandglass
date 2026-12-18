<?php

namespace App\Filament\Resources\Cms\ServiceResource\Pages;

use App\Filament\Resources\Cms\ServiceResource;
use App\Filament\Resources\Cms\Support\PreviewAction;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditService extends EditRecord
{
    protected static string $resource = ServiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            PreviewAction::make(),
            DeleteAction::make(),
        ];
    }
}
