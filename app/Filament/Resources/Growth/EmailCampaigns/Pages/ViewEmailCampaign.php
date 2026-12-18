<?php

namespace App\Filament\Resources\Growth\EmailCampaigns\Pages;

use App\Enums\EmailCampaignStatus as Status;
use App\Enums\EmailSendStatus;
use App\Filament\Resources\Growth\EmailCampaignResource;
use App\Filament\Resources\Growth\EmailTemplates\EmailTemplateResource;
use App\Models\EmailCampaign;
use App\Services\EmailMarketing\CampaignSender;
use App\Services\EmailMarketing\CampaignWorkflow;
use App\Services\EmailMarketing\CampaignWorkflowException;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Carbon;

class ViewEmailCampaign extends ViewRecord
{
    protected static string $resource = EmailCampaignResource::class;

    /** Set by the "Verifică DNS" action: the checklist then includes the live SPF / DKIM / DMARC lookup. */
    public bool $withDns = false;

    public function getTitle(): string
    {
        return (string) $this->getRecord()->name;
    }

    protected function getHeaderActions(): array
    {
        $can = fn (string $action): bool => EmailCampaignResource::userCan($action);
        $in = fn (Status ...$statuses): \Closure => fn (EmailCampaign $record): bool => in_array($record->status, $statuses, true);
        $workflow = fn (): CampaignWorkflow => app(CampaignWorkflow::class);

        $run = function (callable $callback, string $success): void {
            try {
                $result = $callback();
            } catch (CampaignWorkflowException $e) {
                Notification::make()->title('Acțiunea nu a putut fi efectuată')->body($e->getMessage())->danger()->persistent()->send();

                return;
            }

            Notification::make()->title($success)
                ->body(is_array($result) && isset($result['queued']) ? $result['queued'].' destinatari în coadă, '.$result['skipped'].' excluși (motivele sunt în lista de mai jos).' : null)
                ->success()->send();
        };

        return [
            Action::make('submit')->label('Trimite la aprobare')->icon('heroicon-o-arrow-up-circle')->color('primary')
                ->authorize(fn (): bool => $can('update'))->visible($in(Status::Draft))
                ->requiresConfirmation()->modalDescription('După trimiterea la aprobare, conținutul nu mai poate fi modificat decât dacă revine în starea de ciornă.')
                ->action(fn (EmailCampaign $record) => $run(fn () => $workflow()->submitForApproval($record, auth()->user()), 'Campania așteaptă aprobarea.')),

            Action::make('approve')->label('Aprobă')->icon('heroicon-o-check-badge')->color('success')
                ->authorize(fn (): bool => $can('approve'))->visible($in(Status::PendingApproval))
                ->requiresConfirmation()->modalDescription('Aprobați conținutul și lista de destinatari. Aprobarea nu pornește trimiterea – aceasta este un pas separat.')
                ->action(fn (EmailCampaign $record) => $run(fn () => $workflow()->approve($record, auth()->user()), 'Campania a fost aprobată.')),

            Action::make('reject')->label('Respinge')->icon('heroicon-o-x-circle')->color('gray')
                ->authorize(fn (): bool => $can('approve'))->visible($in(Status::PendingApproval))
                ->schema([Textarea::make('reason')->label('Motiv')->rows(2)->maxLength(500)])
                ->action(fn (EmailCampaign $record, array $data) => $run(fn () => $workflow()->reject($record, auth()->user(), $data['reason'] ?? null), 'Campania a revenit în starea de ciornă.')),

            Action::make('start')->label('Pornește trimiterea')->icon('heroicon-o-paper-airplane')->color('primary')
                ->authorize(fn (): bool => $can('send'))->visible($in(Status::Approved, Status::Scheduled))
                ->requiresConfirmation()
                ->modalDescription('Mesajele vor fi trimise treptat, în limitele configurate, către contactele eligibile. Contactele dezabonate, respinse, fără temei legal sau de pe lista de excludere sunt excluse automat.')
                ->action(fn (EmailCampaign $record) => $run(fn () => $workflow()->start($record, auth()->user()), 'Trimiterea a pornit.')),

            Action::make('schedule')->label('Programează')->icon('heroicon-o-calendar')->color('gray')
                ->authorize(fn (): bool => $can('send'))->visible($in(Status::Approved, Status::Scheduled))
                ->schema([DateTimePicker::make('at')->label('Data și ora trimiterii')->seconds(false)->required()->minDate(fn () => now())])
                ->action(fn (EmailCampaign $record, array $data) => $run(fn () => $workflow()->schedule($record, auth()->user(), Carbon::parse($data['at'], config('app.timezone'))), 'Campania a fost programată.')),

            Action::make('pause')->label('Pauză')->icon('heroicon-o-pause')->color('warning')
                ->authorize(fn (): bool => $can('send'))->visible($in(Status::Sending, Status::Scheduled))
                ->action(fn (EmailCampaign $record) => $run(fn () => $workflow()->pause($record, auth()->user()), 'Campania a fost pusă în pauză.')),

            Action::make('resume')->label('Reia trimiterea')->icon('heroicon-o-play')->color('primary')
                ->authorize(fn (): bool => $can('send'))->visible($in(Status::Paused))
                ->requiresConfirmation()
                ->action(fn (EmailCampaign $record) => $run(fn () => $workflow()->resume($record, auth()->user()), 'Trimiterea a fost reluată.')),

            ActionGroup::make([
                Action::make('checkDns')->label('Verifică SPF / DKIM / DMARC')->icon('heroicon-o-shield-check')
                    ->authorize(fn (): bool => $can('view'))
                    ->action(function (): void {
                        $this->withDns = true;
                        Notification::make()->title('Verificarea DNS a fost adăugată în lista de verificări.')->success()->send();
                    }),
                EmailTemplateResource::previewAction(fn (EmailCampaign $record): array => [$record->subject, $record->preheader, $record->html, $record->text]),
                EmailTemplateResource::sendTestAction(fn (EmailCampaign $record): array => [$record->subject, $record->preheader, $record->html, $record->text, $record->from_email, $record->from_name]),
                Action::make('backToDraft')->label('Readu în ciornă (anulează aprobarea)')->icon('heroicon-o-arrow-uturn-left')
                    ->authorize(fn (): bool => $can('update'))->visible($in(Status::PendingApproval, Status::Approved, Status::Scheduled))
                    ->requiresConfirmation()->modalDescription('Campania va putea fi editată din nou, dar va trebui aprobată încă o dată.')
                    ->action(fn (EmailCampaign $record) => $run(fn () => $workflow()->backToDraft($record, auth()->user()), 'Campania este din nou ciornă.')),
                Action::make('requeueFailed')->label('Reîncearcă trimiterile eșuate')->icon('heroicon-o-arrow-path')
                    ->authorize(fn (): bool => $can('send'))
                    ->visible(fn (EmailCampaign $record): bool => in_array($record->status, [Status::Sending, Status::Paused], true)
                        && $record->sends()->where('status', EmailSendStatus::Failed->value)->exists())
                    ->requiresConfirmation()
                    ->modalDescription('Trimiterile eșuate sunt repuse în coadă. Folosiți doar dacă eroarea a fost una temporară (de exemplu serverul SMTP indisponibil): dacă un mesaj a fost totuși livrat, destinatarul îl va primi a doua oară.')
                    ->action(function (EmailCampaign $record): void {
                        $count = app(CampaignSender::class)->requeueFailed($record);
                        audit('email_campaign.requeued_failed', $record, ['count' => $count]);
                        Notification::make()->title($count.' trimiteri repuse în coadă.')->success()->send();
                    }),
                Action::make('cancel')->label('Anulează campania')->icon('heroicon-o-trash')->color('danger')
                    ->authorize(fn (): bool => $can('update'))
                    ->visible($in(Status::Draft, Status::PendingApproval, Status::Approved, Status::Scheduled, Status::Sending, Status::Paused))
                    ->requiresConfirmation()->modalDescription('Mesajele care nu au fost încă trimise nu vor mai fi trimise. Acțiunea este definitivă.')
                    ->action(fn (EmailCampaign $record) => $run(fn () => $workflow()->cancel($record, auth()->user()), 'Campania a fost anulată.')),
            ])->label('Mai multe')->icon('heroicon-o-ellipsis-vertical')->button()->color('gray'),

            EditAction::make(),
        ];
    }
}
