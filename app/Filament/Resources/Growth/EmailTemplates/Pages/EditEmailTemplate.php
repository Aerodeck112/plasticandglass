<?php

namespace App\Filament\Resources\Growth\EmailTemplates\Pages;

use App\Filament\Resources\Growth\EmailTemplates\EmailTemplateResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditEmailTemplate extends EditRecord
{
    protected static string $resource = EmailTemplateResource::class;

    protected function getHeaderActions(): array
    {
        // Preview and test use the current (possibly unsaved) editor content.
        $current = fn (): array => [$this->data['subject'] ?? null, null, $this->data['html'] ?? null, $this->data['text'] ?? null];

        return [
            EmailTemplateResource::previewAction($current),
            EmailTemplateResource::sendTestAction($current),
            DeleteAction::make(),
        ];
    }
}
