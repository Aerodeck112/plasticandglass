<?php

namespace App\Filament\Resources\Crm\Claims\Pages;

use App\Filament\Resources\Crm\Claims\ClaimResource;
use Filament\Resources\Pages\CreateRecord;

class CreateClaim extends CreateRecord
{
    use ChecksDuplicates;

    protected static string $resource = ClaimResource::class;

    protected function beforeCreate(): void
    {
        $this->guardDuplicates();
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (filled($data['insurer_id'] ?? null)) {
            $data['insurer_name'] = null;
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        $this->auditDuplicateOverride();
    }

    protected function getRedirectUrl(): string
    {
        return ClaimResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
