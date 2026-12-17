<?php

namespace App\Filament\Resources\Ai\AiKnowledgeEntryResource\Pages;

use App\Filament\Resources\Ai\AiKnowledgeEntryResource;
use App\Services\Ai\Knowledge\SiteContentImporter;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListAiKnowledgeEntries extends ListRecords
{
    protected static string $resource = AiKnowledgeEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importFromSite')
                ->label('Importă din conținutul site-ului')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->visible(fn (): bool => AiKnowledgeEntryResource::userCan('create') && AiKnowledgeEntryResource::userCan('update'))
                ->authorize(fn (): bool => AiKnowledgeEntryResource::userCan('create') && AiKnowledgeEntryResource::userCan('update'))
                ->requiresConfirmation()
                ->modalHeading('Importă din conținutul site-ului')
                ->modalDescription('Se creează sau se actualizează intrări din serviciile, întrebările frecvente și paginile publicate, plus datele de contact din setări. Intrările generate sunt marcate „Generată din conținutul site-ului” și pot fi editate; cele editate manual nu sunt suprascrise.')
                ->modalSubmitActionLabel('Importă')
                ->action(function (): void {
                    $stats = app(SiteContentImporter::class)->import(Filament::auth()->id());

                    Notification::make()->title(__('ai.knowledge.import_done', $stats))->success()->send();
                }),
            CreateAction::make(),
        ];
    }
}
