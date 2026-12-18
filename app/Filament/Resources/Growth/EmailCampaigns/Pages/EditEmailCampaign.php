<?php

namespace App\Filament\Resources\Growth\EmailCampaigns\Pages;

use App\Filament\Resources\Growth\EmailCampaignResource;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditEmailCampaign extends EditRecord
{
    use DraftsWithAi;

    protected static string $resource = EmailCampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [...$this->editorActions(), ViewAction::make()];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = EmailCampaignResource::normalizeData($data);
        unset($data['status'], $data['created_by'], $data['approved_by'], $data['approved_at']);

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return EmailCampaignResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
