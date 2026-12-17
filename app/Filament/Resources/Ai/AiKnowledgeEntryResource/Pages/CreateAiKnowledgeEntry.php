<?php

namespace App\Filament\Resources\Ai\AiKnowledgeEntryResource\Pages;

use App\Filament\Resources\Ai\AiKnowledgeEntryResource;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;

class CreateAiKnowledgeEntry extends CreateRecord
{
    protected static string $resource = AiKnowledgeEntryResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['source'] = 'manual';
        $data['updated_by'] = Filament::auth()->id();

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
