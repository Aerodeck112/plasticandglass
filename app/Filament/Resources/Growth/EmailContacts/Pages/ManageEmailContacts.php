<?php

namespace App\Filament\Resources\Growth\EmailContacts\Pages;

use App\Enums\ConsentBasis;
use App\Filament\Resources\Growth\Concerns\CsvInput;
use App\Filament\Resources\Growth\EmailContacts\EmailContactResource;
use App\Models\EmailList;
use App\Services\EmailMarketing\ContactImporter;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use InvalidArgumentException;

class ManageEmailContacts extends ManageRecords
{
    protected static string $resource = EmailContactResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Contact nou')
                ->mutateDataUsing(fn (array $data): array => EmailContactResource::withConsentStamp($data)),

            Action::make('import')->label('Importă CSV')->icon('heroicon-o-arrow-up-tray')->color('gray')
                ->authorize(fn (): bool => EmailContactResource::userCan('create'))
                ->modalDescription('Coloane recunoscute: email (obligatoriu), nume, companie, localitate. Temeiul legal și sursa lui sunt obligatorii și se aplică întregului fișier. Contactele existente nu sunt reabonate, iar adresele de pe lista de excludere nu sunt importate.')
                ->schema([
                    ...CsvInput::fields('Prima linie = numele coloanelor.'),
                    Select::make('basis')->label('Temei legal')->required()
                        ->options(collect(ConsentBasis::cases())->reject(fn (ConsentBasis $b) => $b === ConsentBasis::None)
                            ->mapWithKeys(fn (ConsentBasis $b) => [$b->value => $b->label()])->all()),
                    TextInput::make('consent_source')->label('Sursa temeiului legal')->required()->maxLength(255)
                        ->helperText('De exemplu: „formular newsletter site, export din 12.01.2027”.'),
                    Select::make('list_id')->label('Adaugă în lista')
                        ->options(fn (): array => EmailList::query()->orderBy('name')->pluck('name', 'id')->all()),
                    TagsInput::make('tags')->label('Etichete')->placeholder('Adaugă etichetă'),
                    Checkbox::make('confirmed')->label('Confirm că dețin temeiul legal indicat pentru toate adresele din fișier.')->accepted()
                        ->validationMessages(['accepted' => 'Confirmarea este obligatorie.']),
                ])
                ->action(function (array $data): void {
                    abort_unless(EmailContactResource::userCan('create'), 403);

                    $content = CsvInput::content($data);

                    if ($content === null) {
                        Notification::make()->title('Fișierul este gol sau nu a putut fi citit.')->danger()->send();

                        return;
                    }

                    try {
                        $stats = app(ContactImporter::class)->import(
                            $content,
                            ConsentBasis::from($data['basis']),
                            (string) $data['consent_source'],
                            filled($data['list_id'] ?? null) ? EmailList::query()->find($data['list_id']) : null,
                            array_values((array) ($data['tags'] ?? [])),
                        );
                    } catch (InvalidArgumentException $e) {
                        Notification::make()->title('Importul nu a fost efectuat')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    audit('email_contacts.imported', null, $stats + ['basis' => $data['basis'], 'source' => $data['consent_source']]);

                    Notification::make()->title('Import încheiat: '.$stats['created'].' contacte noi.')
                        ->body(sprintf(
                            'Existente adăugate în listă: %d. Păstrate cu starea lor (dezabonate etc.): %d. Pe lista de excludere: %d. Adrese nominale neacceptate pentru temeiul B2B: %d. Invalide: %d.',
                            $stats['attached'], $stats['kept_status'], $stats['suppressed'], $stats['not_generic'], $stats['invalid'],
                        ))
                        ->success()->persistent()->send();
                }),
        ];
    }
}
