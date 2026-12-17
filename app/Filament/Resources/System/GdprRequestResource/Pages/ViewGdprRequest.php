<?php

namespace App\Filament\Resources\System\GdprRequestResource\Pages;

use App\Enums\GdprRequestStatus;
use App\Enums\GdprRequestType;
use App\Filament\Resources\System\GdprRequestResource;
use App\Models\Customer;
use App\Models\GdprRequest;
use App\Services\Gdpr\AnonymizationBlockedException;
use App\Services\Gdpr\Anonymizer;
use App\Services\Gdpr\GdprRequestService;
use App\Services\Gdpr\PersonalDataExporter;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;

/**
 * One GDPR request with its workflow actions. Every action re-checks `gdpr.process` server-side.
 */
class ViewGdprRequest extends ViewRecord
{
    protected static string $resource = GdprRequestResource::class;

    protected function request(): GdprRequest
    {
        /** @var GdprRequest $request */
        $request = $this->getRecord();

        return $request;
    }

    protected function isOpen(): bool
    {
        return ! in_array($this->request()->status, [GdprRequestStatus::Completed, GdprRequestStatus::Rejected], true);
    }

    protected function isVerified(): bool
    {
        return $this->request()->verified_at !== null;
    }

    /**
     * Run a workflow step: permission, domain errors as notifications, fresh data afterwards.
     */
    protected function step(callable $operation, ?string $success = null): void
    {
        abort_unless(GdprRequestResource::canProcess(), 403);

        try {
            $operation();
        } catch (AnonymizationBlockedException $e) {
            Notification::make()->danger()->persistent()->title($e->getMessage())
                ->body($e->blockers === [] ? null : implode(', ', $e->blockers))->send();

            return;
        } catch (DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            return;
        } finally {
            $this->record = $this->request()->fresh() ?? $this->record;
        }

        if ($success) {
            Notification::make()->success()->title($success)->send();
        }
    }

    protected function getHeaderActions(): array
    {
        $can = fn (): bool => GdprRequestResource::canProcess();

        return [
            Action::make('sendVerification')
                ->label(fn (): string => $this->request()->status === GdprRequestStatus::Verifying ? 'Retrimite linkul de verificare' : 'Trimite linkul de verificare')
                ->icon('heroicon-o-envelope')
                ->visible(fn (): bool => $can() && $this->isOpen() && ! $this->isVerified())
                ->requiresConfirmation()
                ->modalDescription('Solicitantul primește pe e-mail un link valabil '.GdprRequestService::VERIFY_VALID_DAYS.' zile. Linkurile trimise anterior devin invalide.')
                ->action(fn () => $this->step(function (): void {
                    if (! app(GdprRequestService::class)->sendVerification($this->request())) {
                        throw new DomainException(__('system.gdpr.errors.mail_failed'));
                    }
                }, 'Linkul de verificare a fost trimis.')),

            Action::make('markVerified')
                ->label('Confirmă identitatea manual')
                ->icon('heroicon-o-identification')
                ->color('gray')
                ->visible(fn (): bool => $can() && $this->isOpen() && ! $this->isVerified())
                ->schema([
                    Textarea::make('method')->label('Cum a fost verificată identitatea?')->required()->minLength(5)->maxLength(500)->rows(3)
                        ->helperText('Ex.: prezentat personal la sediu cu act de identitate; apel telefonic de pe numărul din fișa clientului.'),
                ])
                ->action(fn (array $data) => $this->step(
                    fn () => app(GdprRequestService::class)->markVerifiedManually($this->request(), GdprRequestResource::actor(), (string) $data['method']),
                    'Identitatea a fost confirmată.',
                )),

            Action::make('linkCustomer')
                ->label('Asociază un client')
                ->icon('heroicon-o-link')
                ->color('gray')
                ->visible(fn (): bool => $can() && $this->isOpen() && $this->request()->customer_id === null)
                ->schema([
                    Select::make('customer_id')->label('Client')->required()->searchable()
                        ->getSearchResultsUsing(fn (string $search): array => Customer::query()
                            ->whereNull('anonymized_at')
                            ->where(fn ($q) => $q->where('email', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")
                                ->orWhere('last_name', 'like', "%{$search}%")->orWhere('first_name', 'like', "%{$search}%")->orWhere('company_name', 'like', "%{$search}%"))
                            ->limit(25)->get()->mapWithKeys(fn (Customer $c): array => [$c->id => $c->display_name.' (#'.$c->id.')'])->all())
                        ->getOptionLabelUsing(fn ($value): ?string => Customer::query()->find($value)?->display_name),
                ])
                ->action(fn (array $data) => $this->step(function () use ($data): void {
                    $customer = Customer::query()->whereNull('anonymized_at')->findOrFail($data['customer_id']);
                    $this->request()->forceFill(['customer_id' => $customer->getKey()])->save();
                }, 'Clientul a fost asociat.')),

            Action::make('export')
                ->label('Generează exportul de date')
                ->icon('heroicon-o-archive-box-arrow-down')
                ->visible(fn (): bool => $can() && $this->isOpen() && $this->isVerified())
                ->requiresConfirmation()
                ->modalDescription('Se generează o arhivă ZIP (JSON + HTML + PDF) cu toate datele personale asociate clientului și adresei de e-mail. Arhiva este păstrată '.PersonalDataExporter::RETENTION_DAYS.' zile pe spațiul privat.')
                ->action(fn () => $this->step(function (): void {
                    $service = app(GdprRequestService::class);
                    $service->assertVerified($this->request());

                    $meta = app(PersonalDataExporter::class)->export(
                        $this->request()->customer,
                        $this->request()->email,
                        GdprRequestResource::actor(),
                        $this->request(),
                    );

                    Notification::make()->success()->persistent()
                        ->title('Exportul a fost generat.')
                        ->body('Arhiva poate fi descărcată din secțiunea „Exporturi de date disponibile”.')
                        ->actions([
                            Action::make('download')->label('Descarcă arhiva')->button()
                                ->url(route('gdpr.exports.download', ['export' => $meta['id']]), shouldOpenInNewTab: true),
                        ])
                        ->send();
                })),

            Action::make('rectify')
                ->label('Deschide fișa clientului (rectificare)')
                ->icon('heroicon-o-pencil-square')
                ->color('gray')
                ->visible(fn (): bool => $can() && $this->isOpen() && GdprRequestResource::customerEditUrl($this->request()->customer) !== null)
                ->url(fn (): ?string => GdprRequestResource::customerEditUrl($this->request()->customer), shouldOpenInNewTab: true),

            Action::make('anonymize')
                ->label('Anonimizează datele clientului')
                ->icon('heroicon-o-eye-slash')
                ->color('danger')
                ->visible(fn (): bool => $can() && $this->isOpen() && $this->isVerified()
                    && $this->request()->customer !== null && ! $this->request()->customer->isAnonymized())
                ->modalHeading('Anonimizare ireversibilă')
                ->modalDescription(function (): string {
                    $blockers = app(Anonymizer::class)->blockers($this->request()->customer);

                    return 'Numele, datele de contact, numerele de înmatriculare, seriile de șasiu, textele libere și fișierele atașate ale clientului sunt șterse definitiv. Ofertele, comenzile și dosarele rămân, fără date de identificare. Operațiunea NU poate fi anulată.'
                        .($blockers === [] ? '' : ' ATENȚIE – există înregistrări deschise: '.implode(', ', $blockers).'.');
                })
                ->schema(fn (): array => [
                    TextInput::make('confirmation')->label('Tastați ANONIMIZEAZA pentru confirmare')->required()
                        ->in(['ANONIMIZEAZA'])->validationMessages(['in' => 'Textul de confirmare nu corespunde.']),
                    Toggle::make('force')->label('Anonimizează chiar dacă există comenzi de lucru / dosare deschise')
                        ->visible(fn (): bool => app(Anonymizer::class)->blockers($this->request()->customer) !== [])->live(),
                    Textarea::make('reason')->label('Motivul forțării')->rows(2)->maxLength(500)
                        ->visible(fn (Get $get): bool => (bool) $get('force'))
                        ->required(fn (Get $get): bool => (bool) $get('force')),
                ])
                ->action(fn (array $data) => $this->step(function () use ($data): void {
                    app(GdprRequestService::class)->assertVerified($this->request());

                    $customer = $this->request()->customer;
                    $notifyEmail = $this->request()->email;

                    $counts = app(Anonymizer::class)->anonymize(
                        $customer,
                        GdprRequestResource::actor(),
                        (bool) ($data['force'] ?? false),
                        $data['reason'] ?? null,
                    );

                    // The request itself was scrubbed too; close it and tell the requester at the address captured above.
                    app(GdprRequestService::class)->complete(
                        $this->request()->fresh(),
                        GdprRequestResource::actor(),
                        __('system.gdpr.resolution_anonymized', ['records' => array_sum($counts)]),
                        notifyRequester: true,
                        notifyEmail: $notifyEmail,
                    );
                }, 'Datele au fost anonimizate și solicitarea a fost închisă.')),

            ActionGroup::make([
                Action::make('complete')
                    ->label('Marchează ca rezolvată')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (): bool => $can() && $this->isOpen())
                    ->schema([
                        Textarea::make('resolution')->label('Mod de rezolvare')->required()->minLength(5)->maxLength(5000)->rows(4)
                            ->helperText('Ce s-a făcut și cum a fost transmis răspunsul. Nu includeți date personale care nu sunt necesare.'),
                        Toggle::make('notify')->label('Trimite solicitantului un e-mail de confirmare')->default(true),
                    ])
                    ->action(fn (array $data) => $this->step(function () use ($data): void {
                        if (! $this->isVerified() && $this->request()->type !== GdprRequestType::Objection) {
                            throw new DomainException(__('system.gdpr.errors.not_verified'));
                        }

                        app(GdprRequestService::class)->complete($this->request(), GdprRequestResource::actor(), (string) $data['resolution'], (bool) ($data['notify'] ?? false));
                    }, 'Solicitarea a fost închisă.')),
                Action::make('reject')
                    ->label('Respinge solicitarea')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (): bool => $can() && $this->isOpen())
                    ->schema([
                        Textarea::make('resolution')->label('Motivul respingerii')->required()->minLength(5)->maxLength(5000)->rows(4)
                            ->helperText('Ex.: identitatea nu a putut fi verificată; solicitare vădit nefondată sau repetitivă.'),
                        Toggle::make('notify')->label('Trimite solicitantului un e-mail de informare')->default(true),
                    ])
                    ->action(fn (array $data) => $this->step(
                        fn () => app(GdprRequestService::class)->reject($this->request(), GdprRequestResource::actor(), (string) $data['resolution'], (bool) ($data['notify'] ?? false)),
                        'Solicitarea a fost respinsă.',
                    )),
            ])->label('Închide solicitarea')->icon('heroicon-o-flag')->button()->color('gray'),
        ];
    }
}
