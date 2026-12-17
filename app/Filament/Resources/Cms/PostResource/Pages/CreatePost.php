<?php

namespace App\Filament\Resources\Cms\PostResource\Pages;

use App\Enums\PostStatus;
use App\Filament\Resources\Cms\PostResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePost extends CreateRecord
{
    protected static string $resource = PostResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Every new article starts as a draft written by a person; AI drafts are created by the AI module.
        $data['status'] = PostStatus::Draft->value;
        $data['ai_generated'] = false;
        $data['reviewed_by'] = null;

        return $data;
    }
}
