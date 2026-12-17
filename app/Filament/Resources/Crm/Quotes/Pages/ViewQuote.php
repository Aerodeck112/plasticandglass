<?php

namespace App\Filament\Resources\Crm\Quotes\Pages;

use App\Enums\QuoteStatus;
use App\Filament\Resources\Crm\Quotes\QuoteResource;
use App\Filament\Resources\Crm\WorkOrders\WorkOrderResource;
use App\Models\Quote;
use App\Services\Crm\QuoteService;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewQuote extends ViewRecord
{
    protected static string $resource = QuoteResource::class;

    public function getTitle(): string
    {
        return 'Oferta '.$this->getRecord()->number;
    }

    protected function getHeaderActions(): array
    {
        $can = fn (string $permission): bool => (bool) auth()->user()?->can($permission);

        return [
            Action::make('send')->label(fn (Quote $record): string => $record->sent_at ? 'Retrimite clientului' : 'Trimite clientului')
                ->icon('heroicon-o-paper-airplane')->color('primary')
                ->authorize(fn (): bool => $can('quotes.send'))
                ->visible(fn (Quote $record): bool => QuoteResource::isEditable($record))
                ->modalDescription('Clientul primește pe e-mail oferta în format PDF și un link securizat pentru vizualizare și acceptare online. La fiecare trimitere se generează un link nou (cel vechi nu mai funcționează).')
                ->schema([
                    TextInput::make('email')->label('E-mail destinatar')->email()->required()
                        ->default(fn (Quote $record): ?string => $record->customer?->email ?: $record->lead?->contact_email),
                    Textarea::make('message')->label('Mesaj personal (opțional)')->rows(4)->maxLength(2000),
                ])
                ->action(function (Quote $record, array $data): void {
                    try {
                        $url = app(QuoteService::class)->send($record, $data['email'], auth()->user(), $data['message'] ?? null);
                    } catch (DomainException $e) {
                        Notification::make()->title('Oferta nu a putut fi trimisă')->body($e->getMessage())->danger()->persistent()->send();

                        return;
                    }

                    Notification::make()->title('Oferta a fost pusă în coada de trimitere.')
                        ->body('Link public (afișat o singură dată): '.$url)->success()->persistent()->send();
                }),

            Action::make('pdf')->label('PDF')->icon('heroicon-o-document-arrow-down')->color('gray')
                ->authorize(fn (): bool => $can('quotes.view'))
                ->url(fn (Quote $record): string => route('crm.quotes.pdf', $record), shouldOpenInNewTab: true),

            Action::make('savePdf')->label('Generează și arhivează PDF')->icon('heroicon-o-archive-box-arrow-down')->color('gray')
                ->authorize(fn (): bool => $can('quotes.update'))
                ->action(function (Quote $record): void {
                    app(QuoteService::class)->generatePdf($record, auth()->user());
                    Notification::make()->title('PDF-ul a fost generat și salvat la documentele ofertei.')->success()->send();
                }),

            Action::make('markAccepted')->label('Marchează acceptată')->icon('heroicon-o-check-badge')->color('success')
                ->authorize(fn (): bool => $can('quotes.update'))
                ->visible(fn (Quote $record): bool => $record->isAwaitingAnswer())
                ->modalDescription('Folosiți această acțiune când clientul a acceptat oferta prin alt canal (telefon, la sediu).')
                ->schema([TextInput::make('accepted_name')->label('Numele persoanei care a acceptat')->required()->minLength(3)->maxLength(255)])
                ->action(function (Quote $record, array $data): void {
                    $ok = app(QuoteService::class)->accept($record, $data['accepted_name'].' (înregistrat de '.auth()->user()->name.')', null);
                    Notification::make()->title($ok ? 'Oferta a fost marcată ca acceptată.' : 'Oferta a primit deja un răspuns.')->status($ok ? 'success' : 'warning')->send();
                }),

            Action::make('convertToWorkOrder')->label('Transformă în lucrare')->icon('heroicon-o-wrench-screwdriver')->color('success')
                ->authorize(fn (): bool => $can('work_orders.create'))
                ->visible(fn (Quote $record): bool => $record->status === QuoteStatus::Accepted)
                ->requiresConfirmation()
                ->modalDescription('Se creează o lucrare (fișă de intervenție) cu pozițiile ofertei. Dacă oferta a fost deja transformată, se deschide lucrarea existentă.')
                ->action(function (Quote $record) {
                    $workOrder = app(QuoteService::class)->convertToWorkOrder($record, auth()->user());

                    return redirect(WorkOrderResource::getUrl(auth()->user()->can('work_orders.update') ? 'edit' : 'view', ['record' => $workOrder]));
                }),

            Action::make('cancel')->label('Anulează oferta')->icon('heroicon-o-x-circle')->color('danger')
                ->authorize(fn (): bool => $can('quotes.update'))
                ->visible(fn (Quote $record): bool => QuoteResource::isEditable($record))
                ->requiresConfirmation()
                ->action(function (Quote $record): void {
                    $record->forceFill(['status' => QuoteStatus::Cancelled])->save();
                    audit('quote.cancelled', $record);
                    Notification::make()->title('Oferta a fost anulată.')->success()->send();
                }),

            EditAction::make(),
        ];
    }
}
