<?php

namespace App\Filament\Resources\Growth\EmailCampaigns\Pages;

use App\Filament\Resources\Growth\EmailCampaignResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListEmailCampaigns extends ListRecords
{
    protected static string $resource = EmailCampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Campanie nouă')];
    }
}
