<?php

namespace App\Filament\Resources\Cms\FormDefinitionResource\Pages;

use App\Filament\Resources\Cms\FormDefinitionResource;
use Filament\Resources\Pages\CreateRecord;

class CreateFormDefinition extends CreateRecord
{
    protected static string $resource = FormDefinitionResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return FormDefinitionResource::fromEditor($data);
    }
}
