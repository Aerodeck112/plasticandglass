<?php

namespace App\Filament\Resources\Cms\BeforeAfterResource\Pages;

use App\Filament\Resources\Cms\BeforeAfterResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditBeforeAfter extends EditRecord
{
    protected static string $resource = BeforeAfterResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
