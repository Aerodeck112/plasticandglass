<?php

namespace App\Filament\Resources\Growth\ProspectSources\Pages;

use App\Filament\Resources\Growth\ProspectSources\ProspectSourceResource;
use Filament\Resources\Pages\CreateRecord;

class CreateProspectSource extends CreateRecord
{
    protected static string $resource = ProspectSourceResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // A new source is always disabled; enabling is a separate, confirmed action.
        return ['is_enabled' => false] + ProspectSourceResource::attributesFromState($data);
    }

    protected function getRedirectUrl(): string
    {
        return ProspectSourceResource::getUrl('index');
    }
}
