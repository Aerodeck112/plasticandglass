<?php

namespace App\Filament\Resources\Cms\PortfolioItemResource\Pages;

use App\Filament\Resources\Cms\PortfolioItemResource;
use App\Filament\Resources\Cms\Support\PreviewAction;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPortfolioItem extends EditRecord
{
    protected static string $resource = PortfolioItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            PreviewAction::make(),
            DeleteAction::make(),
        ];
    }
}
