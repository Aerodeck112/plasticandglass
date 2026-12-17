<?php

namespace App\Filament\Resources\Crm\ClaimDocumentTypes\Pages;

use App\Filament\Resources\Crm\ClaimDocumentTypes\ClaimDocumentTypeResource;
use App\Models\ClaimDocumentType;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageClaimDocumentTypes extends ManageRecords
{
    protected static string $resource = ClaimDocumentTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Tip de document nou')
                ->mutateDataUsing(fn (array $data): array => $data + ['sort_order' => (int) ClaimDocumentType::query()->max('sort_order') + 10]),
        ];
    }
}
