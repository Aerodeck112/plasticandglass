<?php

namespace App\Filament\Resources\Crm\PipelineStages\Pages;

use App\Filament\Resources\Crm\PipelineStages\PipelineStageResource;
use App\Models\PipelineStage;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePipelineStages extends ManageRecords
{
    protected static string $resource = PipelineStageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Etapă nouă')
                ->mutateDataUsing(fn (array $data): array => $data + ['sort_order' => (int) PipelineStage::query()->max('sort_order') + 10])
                ->after(fn (PipelineStage $record) => PipelineStageResource::syncDefault($record)),
        ];
    }
}
