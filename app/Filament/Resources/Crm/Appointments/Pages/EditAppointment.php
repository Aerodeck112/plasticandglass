<?php

namespace App\Filament\Resources\Crm\Appointments\Pages;

use App\Filament\Resources\Crm\Appointments\AppointmentResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Carbon;

class EditAppointment extends EditRecord
{
    protected static string $resource = AppointmentResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    protected function beforeSave(): void
    {
        if (AppointmentResource::blocksOnConflict((array) $this->data, (int) $this->getRecord()->getKey())) {
            $this->halt();
        }
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // A re-scheduled appointment gets a fresh reminder.
        if (isset($data['starts_at']) && ! $this->getRecord()->starts_at?->equalTo(Carbon::parse($data['starts_at']))) {
            $data['reminder_sent_at'] = null;
        }

        return $data;
    }
}
