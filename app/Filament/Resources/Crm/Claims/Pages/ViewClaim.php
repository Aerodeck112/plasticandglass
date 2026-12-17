<?php

namespace App\Filament\Resources\Crm\Claims\Pages;

use App\Enums\ClaimStatus;
use App\Enums\DocumentExtractionStatus;
use App\Filament\Resources\Crm\Claims\ClaimResource;
use App\Filament\Resources\Crm\Quotes\QuoteResource;
use App\Filament\Resources\Crm\Vehicles\VehicleResource;
use App\Models\Attachment;
use App\Models\Claim;
use App\Models\Quote;
use App\Models\Vehicle;
use App\Services\Crm\DocumentExtraction\DocumentExtractionService;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Grid;
use Illuminate\Support\HtmlString;

class ViewClaim extends ViewRecord
{
    protected static string $resource = ClaimResource::class;

    public function getTitle(): string
    {
        return 'Dosar '.$this->getRecord()->number;
    }

    public function getSubheading(): ?string
    {
        $missing = $this->getRecord()->missingRequiredDocuments();

        return $missing->isEmpty()
            ? 'Toate documentele obligatorii sunt încărcate.'
            : 'Documente obligatorii lipsă ('.$missing->count().'): '.$missing->pluck('name')->implode(', ');
    }

    protected function getHeaderActions(): array
    {
        $can = fn (string $permission): bool => (bool) auth()->user()?->can($permission);

        return [
            Action::make('changeStatus')->label('Schimbă starea')->icon('heroicon-o-arrow-path')
                ->authorize(fn (): bool => $can('claims.update'))
                ->schema([
                    Select::make('status')->label('Stare nouă')->options(ClaimStatus::options())->required()
                        ->default(fn (Claim $record): ?string => $record->status?->value),
                    TextInput::make('note')->label('Observație (opțional)')->maxLength(500),
                ])
                ->action(function (Claim $record, array $data): void {
                    $change = $record->transitionTo(ClaimStatus::from($data['status']), auth()->user(), $data['note'] ?? null);
                    Notification::make()->title($change ? 'Starea dosarului a fost actualizată.' : 'Dosarul are deja această stare.')
                        ->status($change ? 'success' : 'info')->send();
                }),

            ActionGroup::make([
                $this->extractAction(),
                $this->validateExtractionAction(),
                $this->rejectExtractionAction(),
            ])->label('Date din talon')->icon('heroicon-o-identification')->button()->color('gray')
                ->visible(fn (): bool => $can('claims.update')),

            Action::make('createQuote')->label('Creează deviz (ofertă)')->icon('heroicon-o-document-text')->color('gray')
                ->authorize(fn (): bool => $can('quotes.create'))
                ->action(function (Claim $record) {
                    $quote = Quote::query()->create([
                        'claim_id' => $record->getKey(),
                        'lead_id' => $record->lead_id,
                        'customer_id' => $record->customer_id,
                        'vehicle_id' => $record->vehicle_id,
                        'title' => 'Deviz dosar '.$record->number,
                    ]);

                    return redirect(QuoteResource::getUrl('edit', ['record' => $quote]));
                }),

            Action::make('export')->label('Export dosar (ZIP)')->icon('heroicon-o-archive-box-arrow-down')->color('gray')
                ->authorize(fn (): bool => $can('claims.export'))
                ->url(fn (Claim $record): string => route('crm.claims.export', $record)),

            EditAction::make(),
        ];
    }

    protected function extractAction(): Action
    {
        return Action::make('extractRegistration')->label('Extrage date din talon')->icon('heroicon-o-sparkles')
            ->authorize(fn (): bool => (bool) auth()->user()?->can('claims.update'))
            ->modalDescription(fn (): string => app(DocumentExtractionService::class)->isConfigured()
                ? 'Imaginea talonului este trimisă furnizorului AI configurat doar după confirmarea de mai jos. Datele extrase sunt o propunere: se aplică numai după ce le validați.'
                : 'Extragerea automată este neconfigurată (niciun furnizor AI activ) – nu se trimite nimic în exterior. Se creează o fișă de validare în care puteți completa manual datele din talon.')
            ->schema(function (Claim $record): array {
                $configured = app(DocumentExtractionService::class)->isConfigured();

                return array_filter([
                    Select::make('attachment_id')->label('Imaginea talonului')->required()
                        ->options($this->registrationImages($record))
                        ->helperText('Sunt listate imaginile încărcate la dosar în categoria „Talon / certificat de înmatriculare”.'),
                    $configured
                        ? Checkbox::make('confirm_send')->label('Confirm trimiterea imaginii către furnizorul AI configurat')->accepted()
                            ->validationMessages(['accepted' => 'Imaginea se trimite doar cu confirmarea dumneavoastră explicită.'])
                        : null,
                ]);
            })
            ->action(function (Claim $record, array $data): void {
                // ownership: the attachment must belong to this claim
                $attachment = $record->attachments()->whereKey($data['attachment_id'])->firstOrFail();

                try {
                    $extraction = app(DocumentExtractionService::class)->start($attachment, (bool) ($data['confirm_send'] ?? false), auth()->user());
                } catch (DomainException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }

                match ($extraction->status) {
                    DocumentExtractionStatus::Extracted => Notification::make()->title('Datele au fost extrase')
                        ->body('Verificați-le și validați-le din „Date din talon → Validează datele”. Nimic nu a fost încă aplicat.')->success()->persistent()->send(),
                    DocumentExtractionStatus::Failed => Notification::make()->title('Extragerea a eșuat')
                        ->body(($extraction->error ?: '').' Puteți completa manual datele în fișa de validare.')->danger()->persistent()->send(),
                    default => Notification::make()->title('Extragere automată neconfigurată')
                        ->body(__('crm.extraction.not_configured'))->warning()->persistent()->send(),
                };
            });
    }

    protected function validateExtractionAction(): Action
    {
        return Action::make('validateExtraction')->label('Validează datele')->icon('heroicon-o-check-badge')->color('success')
            ->authorize(fn (): bool => (bool) auth()->user()?->can('claims.update'))
            ->visible(fn (Claim $record): bool => ClaimResource::pendingExtraction($record) !== null)
            ->modalHeading('Validare date din talon')
            ->modalDescription('În stânga sunt valorile propuse de extragere, în dreapta valorile care vor fi salvate. Corectați ce este necesar – datele se copiază în fișa autovehiculului doar după ce apăsați „Validează și aplică”.')
            ->modalSubmitActionLabel('Validează și aplică')
            ->modalWidth('3xl')
            ->fillForm(function (Claim $record): array {
                $extraction = ClaimResource::pendingExtraction($record);
                $extracted = (array) ($extraction?->extracted ?? []);
                $values = [];

                foreach (array_keys(DocumentExtractionService::fields()) as $key) {
                    // proposal first; otherwise what the vehicle already has
                    $values[$key] = $extracted[$key] ?? $record->vehicle?->{$key};
                }

                return ['extracted' => $extracted, 'values' => $values];
            })
            ->schema(function (Claim $record): array {
                $extraction = ClaimResource::pendingExtraction($record);
                $rows = [
                    Placeholder::make('source')->hiddenLabel()->content(new HtmlString(
                        'Document: <strong>'.e($extraction?->attachment?->original_name ?? '–').'</strong> · stare extragere: <strong>'
                        .e($extraction?->status?->label() ?? '–').'</strong>'
                        .($extraction?->error ? '<br><span style="color:#b45309;">'.e($extraction->error).'</span>' : ''))),
                ];

                foreach (DocumentExtractionService::fields() as $key => $label) {
                    $rows[] = Grid::make(2)->schema([
                        TextInput::make('extracted.'.$key)->label($label.' – extras')->disabled()->dehydrated(false)->placeholder('nimic extras'),
                        tap(TextInput::make('values.'.$key)->label($label.' – valoare validată')->maxLength(64), function (TextInput $input) use ($key): void {
                            if ($key === 'vin') {
                                $input->rule(fn () => function (string $attribute, $value, \Closure $fail): void {
                                    $vin = Vehicle::normalizeVin((string) $value);
                                    if ($vin !== null && ! preg_match(VehicleResource::VIN_REGEX, $vin)) {
                                        $fail('Seria de șasiu (VIN) trebuie să aibă exact 17 caractere și nu poate conține literele I, O sau Q.');
                                    }
                                });
                            }
                            if ($key === 'year') {
                                $input->numeric()->minValue(1950)->maxValue((int) date('Y') + 1);
                            }
                        }),
                    ]);
                }

                return $rows;
            })
            ->action(function (Claim $record, array $data): void {
                $extraction = ClaimResource::pendingExtraction($record);

                if (! $extraction) {
                    Notification::make()->title('Nu există o extragere de validat.')->warning()->send();

                    return;
                }

                app(DocumentExtractionService::class)->validate($extraction, (array) ($data['values'] ?? []), auth()->user(), $record);

                Notification::make()->title('Datele au fost validate și aplicate autovehiculului dosarului.')->success()->send();
            });
    }

    protected function rejectExtractionAction(): Action
    {
        return Action::make('rejectExtraction')->label('Respinge extragerea')->icon('heroicon-o-x-mark')->color('danger')
            ->authorize(fn (): bool => (bool) auth()->user()?->can('claims.update'))
            ->visible(fn (Claim $record): bool => ClaimResource::pendingExtraction($record) !== null)
            ->requiresConfirmation()
            ->modalDescription('Datele propuse sunt abandonate; nimic nu se copiază în fișa autovehiculului.')
            ->action(function (Claim $record): void {
                if ($extraction = ClaimResource::pendingExtraction($record)) {
                    app(DocumentExtractionService::class)->reject($extraction, auth()->user());
                    Notification::make()->title('Extragerea a fost respinsă.')->success()->send();
                }
            });
    }

    /** @return array<int, string> */
    protected function registrationImages(Claim $record): array
    {
        return $record->attachments()->where('category', 'registration')->where('mime', 'like', 'image/%')->latest('id')->get()
            ->mapWithKeys(fn (Attachment $a): array => [$a->getKey() => $a->original_name.' ('.$a->created_at?->format('d.m.Y H:i').')'])->all();
    }
}
