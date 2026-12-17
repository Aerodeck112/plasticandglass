<?php

namespace App\Filament\Resources\System\GdprRequestResource\Pages;

use App\Filament\Resources\System\GdprRequestResource;
use App\Models\GdprRequest;
use App\Services\Gdpr\GdprRequestService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateGdprRequest extends CreateRecord
{
    protected static string $resource = GdprRequestResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $request = app(GdprRequestService::class)->create([
            'type' => $data['type'],
            'email' => $data['email'],
            'requester_name' => $data['requester_name'] ?? null,
            'details' => $data['details'] ?? null,
        ]);

        audit('gdpr.request_received', $request, ['channel' => 'back_office']);

        return $request;
    }

    protected function afterCreate(): void
    {
        if (! ($this->data['send_verification'] ?? false) || ! GdprRequestResource::canProcess()) {
            return;
        }

        /** @var GdprRequest $request */
        $request = $this->record;

        if (! app(GdprRequestService::class)->sendVerification($request)) {
            Notification::make()->warning()->persistent()
                ->title('Linkul de verificare nu a putut fi trimis.')
                ->body('Verificați setările de e-mail și retrimiteți linkul din pagina solicitării.')
                ->send();
        }
    }

    protected function getRedirectUrl(): string
    {
        return GdprRequestResource::getUrl('view', ['record' => $this->record]);
    }
}
