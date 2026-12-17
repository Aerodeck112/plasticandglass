<?php

namespace App\Filament\Resources\Cms\FormSubmissionResource\Pages;

use App\Filament\Resources\Cms\FormSubmissionResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\ViewRecord;

class ViewFormSubmission extends ViewRecord
{
    protected static string $resource = FormSubmissionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make(FormSubmissionResource::statusActions())
                ->label('Schimbă starea')
                ->icon('heroicon-o-flag')
                ->button(),
            DeleteAction::make(),
        ];
    }
}
