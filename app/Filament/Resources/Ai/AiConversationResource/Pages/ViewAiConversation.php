<?php

namespace App\Filament\Resources\Ai\AiConversationResource\Pages;

use App\Enums\AiConversationStatus;
use App\Enums\AiMessageRole;
use App\Filament\Resources\Ai\AiConversationResource;
use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Models\AiConversation;
use App\Models\Attachment;
use App\Services\Ai\PublicChat\HandoffService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;

/**
 * Transcript of a website chat with the handoff actions: assign to self, reply as operator, close.
 *
 * @property-read AiConversation $record
 */
class ViewAiConversation extends Page
{
    use InteractsWithRecord;

    protected static string $resource = AiConversationResource::class;

    protected string $view = 'filament.ai.conversation';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        abort_unless(AiConversationResource::canView($this->getRecord()), 403);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Conversația #'.$this->getRecord()->getKey();
    }

    public function getBreadcrumb(): string
    {
        return 'Transcriere';
    }

    protected function canHandle(): bool
    {
        return AiConversationResource::userCan('update');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('assign')
                ->label('Preia conversația')
                ->icon('heroicon-o-hand-raised')
                ->color('primary')
                ->visible(fn (): bool => $this->canHandle()
                    && $this->getRecord()->status !== AiConversationStatus::Closed
                    && (int) $this->getRecord()->assigned_to !== (int) Filament::auth()->id())
                ->authorize(fn (): bool => $this->canHandle())
                ->action(function (HandoffService $handoff): void {
                    $handoff->assign($this->getRecord(), Filament::auth()->user());
                    $this->getRecord()->refresh();

                    Notification::make()->title('Ați preluat conversația. Asistentul automat nu mai răspunde vizitatorului.')->success()->send();
                }),

            Action::make('reply')
                ->label('Răspunde ca operator')
                ->icon('heroicon-o-paper-airplane')
                ->visible(fn (): bool => $this->canHandle() && $this->getRecord()->status !== AiConversationStatus::Closed)
                ->authorize(fn (): bool => $this->canHandle())
                ->schema([
                    Textarea::make('text')
                        ->label('Mesaj pentru vizitator')
                        ->required()
                        ->rows(5)
                        ->maxLength(2000)
                        ->helperText('Vizitatorul vede mesajul în fereastra de chat cât timp o are deschisă. Dacă a lăsat date de contact, folosiți-le pentru a-l contacta direct.'),
                ])
                ->modalSubmitActionLabel('Trimite')
                ->action(function (array $data, HandoffService $handoff): void {
                    $handoff->reply($this->getRecord(), Filament::auth()->user(), (string) $data['text']);
                    $this->getRecord()->refresh();

                    Notification::make()->title('Mesaj trimis.')->success()->send();
                }),

            Action::make('close')
                ->label('Închide conversația')
                ->icon('heroicon-o-lock-closed')
                ->color('gray')
                ->visible(fn (): bool => $this->canHandle() && $this->getRecord()->status !== AiConversationStatus::Closed)
                ->authorize(fn (): bool => $this->canHandle())
                ->requiresConfirmation()
                ->modalDescription('Vizitatorul nu va mai putea scrie în această conversație.')
                ->action(function (HandoffService $handoff): void {
                    $handoff->close($this->getRecord(), Filament::auth()->user());
                    $this->getRecord()->refresh();

                    Notification::make()->title('Conversația a fost închisă.')->success()->send();
                }),

            Action::make('lead')
                ->label(fn (): string => 'Solicitarea '.$this->getRecord()->lead?->reference)
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->visible(fn (): bool => $this->leadUrl() !== null)
                ->url(fn (): ?string => $this->leadUrl()),
        ];
    }

    /**
     * Link to the CRM lead created from this chat – only when the user may see leads.
     */
    public function leadUrl(): ?string
    {
        $lead = $this->getRecord()->lead;
        $resource = LeadResource::class;

        if ($lead === null || ! Filament::auth()->user()?->can('leads.view') || ! class_exists($resource)) {
            return null;
        }

        try {
            return $resource::getUrl('view', ['record' => $lead]);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $record = $this->getRecord();

        return [
            'conversation' => $record,
            'messages' => $this->transcript(),
            'photos' => Attachment::query()
                ->where('attachable_type', $record->getMorphClass())
                ->where('attachable_id', $record->getKey())
                ->get(),
            'leadUrl' => $this->leadUrl(),
            'showContact' => (bool) Filament::auth()->user()?->can('leads.view'),
        ];
    }

    /**
     * @return Collection<int, array{who: string, role: string, text: string, at: ?string, flagged: bool, note: ?string}>
     */
    protected function transcript(): Collection
    {
        return $this->getRecord()->messages()->get()
            ->filter(fn ($m): bool => in_array($m->role, [AiMessageRole::User, AiMessageRole::Assistant], true))
            ->map(function ($m): array {
                $operator = (bool) ($m->meta['operator'] ?? false);
                $role = $m->role === AiMessageRole::User ? 'visitor' : ($operator ? 'operator' : 'assistant');
                $notes = [];

                if ($m->meta['policy_violations'] ?? null) {
                    $notes[] = 'Răspunsul modelului a fost înlocuit (regulă încălcată: '.implode(', ', (array) $m->meta['policy_violations']).').';
                }

                if ($m->meta['invalid_output'] ?? false) {
                    $notes[] = 'Răspunsul modelului a fost invalid și a fost înlocuit cu un mesaj standard.';
                }

                if (($m->meta['mode'] ?? null) === 'guided') {
                    $notes[] = 'Răspuns fără AI (din baza de cunoștințe).';
                }

                return [
                    'who' => __('ai.roles.'.$role),
                    'role' => $role,
                    'text' => (string) $m->content,
                    'at' => $m->created_at?->timezone('Europe/Bucharest')->format('d.m.Y H:i'),
                    'flagged' => (bool) $m->flagged,
                    'note' => $notes ? implode(' ', $notes) : null,
                ];
            })
            ->values();
    }
}
