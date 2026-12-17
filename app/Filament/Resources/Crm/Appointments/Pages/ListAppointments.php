<?php

namespace App\Filament\Resources\Crm\Appointments\Pages;

use App\Filament\Pages\Crm\AppointmentCalendar;
use App\Filament\Resources\Crm\Appointments\AppointmentResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAppointments extends ListRecords
{
    protected static string $resource = AppointmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('calendar')->label('Calendar')->icon('heroicon-o-calendar-days')->color('gray')->url(AppointmentCalendar::getUrl()),
            CreateAction::make()->label('Programare nouă'),
        ];
    }
}
