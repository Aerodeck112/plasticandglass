<?php

namespace App\Filament\Resources\Growth\ProspectingRuns\Pages;

use App\Filament\Resources\Growth\ProspectingRuns\ProspectingRunResource;
use Filament\Resources\Pages\ViewRecord;

class ViewProspectingRun extends ViewRecord
{
    protected static string $resource = ProspectingRunResource::class;

    public function getTitle(): string
    {
        return 'Rularea nr. '.$this->getRecord()->getKey();
    }
}
