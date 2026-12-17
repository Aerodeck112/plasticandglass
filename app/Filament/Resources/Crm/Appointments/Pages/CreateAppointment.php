<?php

namespace App\Filament\Resources\Crm\Appointments\Pages;

use App\Filament\Resources\Crm\Appointments\AppointmentResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAppointment extends CreateRecord
{
    protected static string $resource = AppointmentResource::class;

    protected function beforeCreate(): void
    {
        if (AppointmentResource::blocksOnConflict((array) $this->data)) {
            $this->halt();
        }
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $data + ['created_by' => auth()->id()];
    }

    protected function getRedirectUrl(): string
    {
        return AppointmentResource::getUrl('index');
    }
}
