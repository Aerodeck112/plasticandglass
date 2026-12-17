<?php

namespace App\Filament\Resources\Growth\EmailSuppressions\Pages;

use App\Filament\Resources\Growth\Concerns\CsvInput;
use App\Filament\Resources\Growth\EmailSuppressions\EmailSuppressionResource;
use App\Services\EmailMarketing\SubscriptionManager;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageEmailSuppressions extends ManageRecords
{
    protected static string $resource = EmailSuppressionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('add')->label('Exclude o adresă')->icon('heroicon-o-plus')
                ->authorize(fn (): bool => EmailSuppressionResource::userCan('create'))
                ->schema([
                    TextInput::make('email')->label('E-mail')->email()->required()->maxLength(255),
                    TextInput::make('note')->label('Motiv / sursă (opțional)')->maxLength(60),
                ])
                ->action(function (array $data): void {
                    app(SubscriptionManager::class)->suppress((string) $data['email'], 'manual', filled($data['note'] ?? null) ? (string) $data['note'] : 'admin');
                    audit('email_suppression.added', null, ['email_hash' => hash('sha256', mb_strtolower(trim((string) $data['email'])))]);
                    Notification::make()->title('Adresa a fost adăugată pe lista de excludere.')->success()->send();
                }),

            Action::make('import')->label('Importă')->icon('heroicon-o-arrow-up-tray')->color('gray')
                ->authorize(fn (): bool => EmailSuppressionResource::userCan('create'))
                ->modalDescription('O adresă pe linie sau un CSV cu coloana „email”. Compararea se face fără a ține cont de majuscule.')
                ->schema([
                    Select::make('type')->label('Tipul listei')->required()->default('suppression')->options([
                        'suppression' => 'Adrese de exclus (dezabonări din alt sistem etc.)',
                        'bounce' => 'Respingeri definitive (hard bounce)',
                        'complaint' => 'Reclamații de spam',
                    ]),
                    ...CsvInput::fields('O adresă pe linie.'),
                ])
                ->action(function (array $data): void {
                    abort_unless(EmailSuppressionResource::userCan('create'), 403);

                    $content = CsvInput::content($data);

                    if ($content === null) {
                        Notification::make()->title('Fișierul este gol sau nu a putut fi citit.')->danger()->send();

                        return;
                    }

                    $result = app(SubscriptionManager::class)->import($content, (string) $data['type'], 'import');
                    audit('email_suppression.imported', null, $result + ['type' => $data['type']]);

                    Notification::make()->title('Import încheiat: '.$result['processed'].' adrese procesate, '.$result['invalid'].' invalide.')->success()->send();
                }),
        ];
    }
}
