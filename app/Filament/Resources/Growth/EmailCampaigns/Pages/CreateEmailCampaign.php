<?php

namespace App\Filament\Resources\Growth\EmailCampaigns\Pages;

use App\Enums\EmailCampaignStatus;
use App\Filament\Resources\Growth\EmailCampaignResource;
use Filament\Resources\Pages\CreateRecord;

class CreateEmailCampaign extends CreateRecord
{
    use DraftsWithAi;

    protected static string $resource = EmailCampaignResource::class;

    protected function getHeaderActions(): array
    {
        return $this->editorActions();
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Always a draft authored by the current user; approval is a separate step.
        return ['status' => EmailCampaignStatus::Draft, 'created_by' => auth()->id()] + EmailCampaignResource::normalizeData($data);
    }

    protected function getRedirectUrl(): string
    {
        return EmailCampaignResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
