<?php

namespace App\Filament\Resources\Cms\FormDefinitionResource\Pages;

use App\Filament\Resources\Cms\FormDefinitionResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditFormDefinition extends EditRecord
{
    protected static string $resource = FormDefinitionResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return FormDefinitionResource::toEditor($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return FormDefinitionResource::fromEditor($data);
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
