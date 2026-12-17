<?php

namespace App\Filament\Resources\Growth\ProspectSources\Pages;

use App\Filament\Resources\Growth\ProspectSources\ProspectSourceResource;
use App\Models\ProspectSource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditProspectSource extends EditRecord
{
    protected static string $resource = ProspectSourceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ProspectSourceResource::testAction(),
            ProspectSourceResource::toggleAction(),
            DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return ProspectSourceResource::stateFromRecord($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var ProspectSource $record */
        $record = $this->getRecord();

        return ProspectSourceResource::attributesFromState($data, $record);
    }

    protected function afterSave(): void
    {
        // Reload so a typed secret does not linger in the component state.
        $this->fillForm();
    }
}
