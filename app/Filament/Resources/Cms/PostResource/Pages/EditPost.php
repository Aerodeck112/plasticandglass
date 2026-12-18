<?php

namespace App\Filament\Resources\Cms\PostResource\Pages;

use App\Filament\Resources\Cms\PostResource;
use App\Filament\Resources\Cms\Support\PreviewAction;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPost extends EditRecord
{
    protected static string $resource = PostResource::class;

    protected function getHeaderActions(): array
    {
        $refresh = fn () => $this->refreshFormData(['published_at']);

        return [
            PostResource::submitForReviewAction()->record($this->getRecord())->after($refresh),
            PostResource::approveAction()->record($this->getRecord())->after($refresh),
            PostResource::unpublishAction()->record($this->getRecord())->after($refresh),
            PreviewAction::make(),
            DeleteAction::make(),
        ];
    }
}
