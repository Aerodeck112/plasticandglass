<?php

namespace App\Filament\Resources\Crm\Leads\Pages;

use App\Events\LeadCreated;
use App\Filament\Resources\Crm\Leads\LeadResource;
use Filament\Resources\Pages\CreateRecord;

class CreateLead extends CreateRecord
{
    protected static string $resource = LeadResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['source'] = filled($data['source'] ?? null) ? $data['source'] : 'manual';

        return $data;
    }

    protected function afterCreate(): void
    {
        // Typed in by staff: colleagues get the in-app notification, no e-mail.
        LeadCreated::dispatch($this->getRecord(), false);
    }

    protected function getRedirectUrl(): string
    {
        return LeadResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
