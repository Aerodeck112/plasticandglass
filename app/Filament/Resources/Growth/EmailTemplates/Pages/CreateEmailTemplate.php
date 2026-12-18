<?php

namespace App\Filament\Resources\Growth\EmailTemplates\Pages;

use App\Enums\EmailTemplateType;
use App\Filament\Resources\Growth\EmailTemplates\EmailTemplateResource;
use App\Services\EmailMarketing\PlaceholderRenderer;
use Filament\Resources\Pages\CreateRecord;

class CreateEmailTemplate extends CreateRecord
{
    protected static string $resource = EmailTemplateResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return ['type' => EmailTemplateType::Marketing, 'variables' => array_keys(PlaceholderRenderer::VARIABLES)] + $data;
    }

    protected function getRedirectUrl(): string
    {
        return EmailTemplateResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
