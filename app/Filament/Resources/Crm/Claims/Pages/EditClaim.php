<?php

namespace App\Filament\Resources\Crm\Claims\Pages;

use App\Filament\Resources\Crm\Claims\ClaimResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditClaim extends EditRecord
{
    use ChecksDuplicates;

    protected static string $resource = ClaimResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make(), DeleteAction::make(), RestoreAction::make()];
    }

    protected function beforeSave(): void
    {
        $this->guardDuplicates((int) $this->getRecord()->getKey());
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (filled($data['insurer_id'] ?? null)) {
            $data['insurer_name'] = null;
        }

        return $data;
    }

    protected function afterSave(): void
    {
        $this->auditDuplicateOverride();
    }

    protected function getRedirectUrl(): ?string
    {
        return ClaimResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    public function getRelationManagers(): array
    {
        return [];
    }
}
