<?php

namespace App\Filament\Resources\Growth\Prospects\Pages;

use App\Enums\ConsentBasis;
use App\Enums\ProspectStatus;
use App\Filament\Resources\Growth\Prospects\ProspectResource;
use App\Models\EmailList;
use App\Models\Prospect;
use App\Services\Prospecting\Http\FetchException;
use App\Services\Prospecting\ProposalGenerator;
use App\Services\Prospecting\ProspectReview;
use App\Services\Prospecting\ProspectScorer;
use App\Services\Prospecting\WebsiteEnricher;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewProspect extends ViewRecord
{
    protected static string $resource = ProspectResource::class;

    public function getTitle(): string
    {
        return (string) $this->getRecord()->company_name;
    }

    protected function getHeaderActions(): array
    {
        $can = fn (string $permission): bool => (bool) auth()->user()?->can($permission);
        $review = fn (): ProspectReview => app(ProspectReview::class);
        $locked = fn (Prospect $record): bool => in_array($record->status, [ProspectStatus::DoNotContact, ProspectStatus::Converted], true);

        $guard = function (callable $callback, string $success): void {
            try {
                $callback();
            } catch (DomainException $e) {
                Notification::make()->title('Acțiunea nu a putut fi efectuată')->body($e->getMessage())->danger()->send();

                return;
            }

            Notification::make()->title($success)->success()->send();
        };

        return [
            Action::make('approve')->label('Aprobă')->icon('heroicon-o-check-badge')->color('success')
                ->authorize(fn (): bool => $can('prospects.approve'))
                ->visible(fn (Prospect $record): bool => ! $locked($record) && $record->status !== ProspectStatus::Approved)
                ->requiresConfirmation()
                ->modalDescription('Aprobarea confirmă că datele au fost verificate și că prospectul poate fi contactat de echipă. Aprobarea nu trimite niciun mesaj.')
                ->action(fn (Prospect $record) => $guard(fn () => $review()->approve($record, auth()->user()), 'Prospectul a fost aprobat.')),

            Action::make('reject')->label('Respinge')->icon('heroicon-o-x-circle')->color('gray')
                ->authorize(fn (): bool => $can('prospects.approve'))
                ->visible(fn (Prospect $record): bool => ! $locked($record) && $record->status !== ProspectStatus::Rejected)
                ->schema([Textarea::make('reason')->label('Motiv (opțional)')->rows(2)->maxLength(500)])
                ->action(fn (Prospect $record, array $data) => $guard(fn () => $review()->reject($record, auth()->user(), $data['reason'] ?? null), 'Prospectul a fost respins.')),

            Action::make('convert')->label('Transformă în client')->icon('heroicon-o-user-plus')->color('primary')
                ->authorize(fn (): bool => $can('prospects.approve') && $can('customers.create') && $can('leads.create'))
                ->visible(fn (Prospect $record): bool => in_array($record->status, [ProspectStatus::Approved, ProspectStatus::Contacted, ProspectStatus::Replied], true))
                ->requiresConfirmation()
                ->modalDescription('Se creează un client de tip companie (sau se folosește clientul existent cu același CUI / e-mail) și o solicitare B2B deschisă în CRM. Nu se trimite niciun mesaj.')
                ->action(fn (Prospect $record) => $guard(fn () => $review()->convert($record, auth()->user()), 'Clientul și solicitarea B2B au fost create.')),

            Action::make('addToList')->label('Adaugă în listă de e-mail')->icon('heroicon-o-envelope')->color('gray')
                ->authorize(fn (): bool => $can('prospects.approve') && $can('email_marketing.create'))
                ->visible(fn (Prospect $record): bool => $record->status === ProspectStatus::Approved)
                ->disabled(fn (Prospect $record): bool => $review()->listBlocker($record) !== null)
                ->tooltip(fn (Prospect $record): ?string => $review()->listBlocker($record))
                ->modalDescription('Adăugarea în listă nu trimite nimic. Orice campanie către această listă trebuie aprobată separat. O adresă publicată pe un site nu reprezintă un acord pentru comunicări comerciale – alegeți temeiul legal doar după ce l-ați verificat.')
                ->schema([
                    Select::make('list_id')->label('Listă')->required()
                        ->options(fn (): array => EmailList::query()->orderBy('name')->pluck('name', 'id')->all()),
                    Select::make('basis')->label('Temei legal')->required()
                        ->options(collect(ProspectReview::LIST_BASES)->mapWithKeys(fn (ConsentBasis $b) => [$b->value => $b->label()])->all()),
                    TextInput::make('basis_source')->label('Sursa / justificarea temeiului')->required()->maxLength(255)
                        ->helperText('De exemplu: „acord primit telefonic la data …” sau „evaluare interes legitim B2B nr. …”.'),
                    Checkbox::make('confirmed')->label((string) __('growth.legal_basis.confirmation'))->accepted()
                        ->validationMessages(['accepted' => 'Confirmarea este obligatorie.']),
                ])
                ->action(function (Prospect $record, array $data) use ($guard, $review): void {
                    $guard(fn () => $review()->addToList(
                        $record,
                        EmailList::query()->findOrFail($data['list_id']),
                        ConsentBasis::from($data['basis']),
                        (string) $data['basis_source'],
                        (bool) ($data['confirmed'] ?? false),
                        auth()->user(),
                    ), 'Contactul a fost adăugat în listă. Nu a fost trimis niciun mesaj.');
                }),

            ActionGroup::make([
                Action::make('editProposal')->label('Editează ciorna')->icon('heroicon-o-pencil-square')
                    ->authorize(fn (): bool => $can('prospects.update'))
                    ->fillForm(fn (Prospect $record): array => ['proposal_subject' => $record->proposal_subject, 'proposal_draft' => $record->proposal_draft])
                    ->schema([
                        TextInput::make('proposal_subject')->label('Subiect')->maxLength(255),
                        Textarea::make('proposal_draft')->label('Text')->rows(14)->maxLength(10000),
                    ])
                    ->action(function (Prospect $record, array $data): void {
                        $record->update(['proposal_subject' => $data['proposal_subject'] ?? null, 'proposal_draft' => $data['proposal_draft'] ?? null]);
                        Notification::make()->title('Ciorna a fost salvată. Nu a fost trimis niciun mesaj.')->success()->send();
                    }),

                Action::make('generateProposal')->label('Generează ciorna de propunere')->icon('heroicon-o-sparkles')
                    ->authorize(fn (): bool => $can('prospects.update'))
                    ->requiresConfirmation()
                    ->modalDescription(fn (): string => app(ProposalGenerator::class)->aiConfigured()
                        ? 'Ciorna existentă va fi înlocuită. Se folosește asistentul AI, doar pe baza datelor verificate ale prospectului; dacă nu răspunde, se folosește șablonul standard. Nu se trimite nimic.'
                        : 'Ciorna existentă va fi înlocuită. Asistentul AI nu este configurat, deci se folosește șablonul standard. Nu se trimite nimic.')
                    ->action(function (Prospect $record): void {
                        $result = app(ProposalGenerator::class)->generate($record);
                        $record->update(['proposal_subject' => $result['subject'], 'proposal_draft' => $result['body']]);
                        audit('prospect.proposal_generated', $record, ['via' => $result['via']]);

                        Notification::make()
                            ->title($result['via'] === 'ai' ? 'Ciornă generată cu asistentul AI.' : 'Ciornă generată din șablon.')
                            ->body($result['error'] ? 'AI indisponibil: '.$result['error'] : 'Verificați și editați textul înainte de orice utilizare.')
                            ->success()->send();
                    }),

                Action::make('enrich')->label('Verifică datele pe site-ul companiei')->icon('heroicon-o-globe-alt')
                    ->authorize(fn (): bool => $can('prospects.update'))
                    ->visible(fn (Prospect $record): bool => filled($record->website))
                    ->requiresConfirmation()
                    ->modalDescription('Se citesc cel mult 3 pagini publice de pe site-ul companiei, cu respectarea robots.txt. Se colectează doar date la nivel de companie.')
                    ->action(function (Prospect $record): void {
                        try {
                            $result = app(WebsiteEnricher::class)->enrich($record);
                        } catch (FetchException $e) {
                            Notification::make()->title('Site-ul nu a putut fi citit')->body($e->getMessage())->danger()->send();

                            return;
                        }

                        app(ProspectScorer::class)->apply($record->refresh());
                        Notification::make()->title($result['message'])->status($result['ok'] ? 'success' : 'warning')->send();
                    }),

                Action::make('rescore')->label('Recalculează scorul')->icon('heroicon-o-calculator')
                    ->authorize(fn (): bool => $can('prospects.update'))
                    ->action(function (Prospect $record): void {
                        app(ProspectScorer::class)->apply($record);
                        Notification::make()->title('Scorul a fost recalculat: '.$record->score.' / 100.')->success()->send();
                    }),

                Action::make('doNotContact')->label('Marchează „nu contacta”')->icon('heroicon-o-no-symbol')->color('danger')
                    ->authorize(fn (): bool => $can('prospects.update'))
                    ->visible(fn (Prospect $record): bool => $record->status !== ProspectStatus::DoNotContact)
                    ->requiresConfirmation()
                    ->modalDescription('Prospectul nu va mai putea fi contactat, iar adresa lui de e-mail este adăugată pe lista de excludere. Acțiunea este definitivă.')
                    ->schema([Textarea::make('reason')->label('Motiv (opțional)')->rows(2)->maxLength(500)])
                    ->action(fn (Prospect $record, array $data) => $guard(fn () => $review()->doNotContact($record, auth()->user(), $data['reason'] ?? null), 'Prospectul a fost marcat „nu contacta”.')),
            ])->label('Mai multe')->icon('heroicon-o-ellipsis-vertical')->button()->color('gray'),

            EditAction::make(),
        ];
    }
}
