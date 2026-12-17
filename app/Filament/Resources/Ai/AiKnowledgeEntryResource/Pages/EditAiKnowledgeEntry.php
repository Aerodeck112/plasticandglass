<?php

namespace App\Filament\Resources\Ai\AiKnowledgeEntryResource\Pages;

use App\Filament\Resources\Ai\AiKnowledgeEntryResource;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;

class EditAiKnowledgeEntry extends EditRecord
{
    protected static string $resource = AiKnowledgeEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Marks the entry as hand-edited: the site import will no longer overwrite it.
        $data['updated_by'] = Filament::auth()->id();

        return $data;
    }

    public function getSubheading(): ?string
    {
        return match ($this->getRecord()->source) {
            'site' => 'Intrare generată din conținutul site-ului. După ce o editați, importul nu o mai suprascrie.',
            'seed' => 'Model generic livrat cu aplicația. Verificați și adaptați textul înainte de publicare.',
            default => null,
        };
    }
}
