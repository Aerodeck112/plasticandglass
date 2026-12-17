<?php

namespace App\Filament\Pages\Crm;

use App\Filament\Resources\Crm\Concerns\CrmForm;
use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Models\Lead;
use App\Models\PipelineStage;
use App\Services\Crm\LeadStageService;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/**
 * Pipeline board: one column per pipeline stage, cards moved by drag & drop (mouse and touch) or with the
 * per-card "Mută în…" selector. Every move goes through LeadStageService → Lead::moveToStage (history recorded).
 * Moving to a "lost" stage opens a modal that requires the reason.
 */
class LeadKanban extends Page
{
    /** Cards rendered per column (the header always shows the real total). */
    public const PER_COLUMN = 40;

    protected static ?string $slug = 'crm/pipeline';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-view-columns';

    protected static string|\UnitEnum|null $navigationGroup = 'CRM';

    protected static ?int $navigationSort = 11;

    protected static ?string $navigationLabel = 'Pipeline (Kanban)';

    protected static ?string $title = 'Pipeline solicitări';

    protected string $view = 'filament.crm.pages.lead-kanban';

    /** '' = everyone, 'me', 'none' (unassigned) or a user id. */
    #[Url(as: 'responsabil')]
    public string $assignee = '';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('leads.view');
    }

    public function canMove(): bool
    {
        return (bool) auth()->user()?->can('leads.update');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('list')->label('Listă')->icon('heroicon-o-table-cells')->color('gray')->url(LeadResource::getUrl('index')),
            Action::make('create')->label('Solicitare nouă')->icon('heroicon-o-plus')
                ->visible(fn (): bool => (bool) auth()->user()?->can('leads.create'))
                ->url(LeadResource::getUrl('create')),
        ];
    }

    /** Called by the board (drop) and by the per-card selector. */
    public function moveLead(int $leadId, int $stageId): void
    {
        abort_unless($this->canMove(), 403);

        $lead = Lead::query()->findOrFail($leadId);
        $stage = PipelineStage::query()->findOrFail($stageId);

        if ((int) $lead->pipeline_stage_id === (int) $stage->getKey()) {
            return;
        }

        if ($stage->is_lost) {
            $this->mountAction('markLost', ['lead' => $lead->getKey(), 'stage' => $stage->getKey()]);

            return;
        }

        $this->performMove($lead, $stage);
    }

    public function markLostAction(): Action
    {
        return Action::make('markLost')
            ->modalHeading('Marchează solicitarea ca pierdută')
            ->modalDescription('Motivul este obligatoriu și rămâne în istoricul solicitării.')
            ->modalSubmitActionLabel('Mută în „pierdut”')
            ->color('danger')
            ->authorize(fn (): bool => $this->canMove())
            ->schema([
                Textarea::make('lost_reason')->label('Motivul pierderii')->required()->minLength(3)->maxLength(500)->rows(3),
            ])
            ->action(function (array $data, array $arguments): void {
                $lead = Lead::query()->findOrFail((int) ($arguments['lead'] ?? 0));
                $stage = PipelineStage::query()->where('is_lost', true)->findOrFail((int) ($arguments['stage'] ?? 0));

                $this->performMove($lead, $stage, $data['lost_reason']);
            });
    }

    protected function performMove(Lead $lead, PipelineStage $stage, ?string $lostReason = null): void
    {
        try {
            $moved = app(LeadStageService::class)->move($lead, $stage, auth()->user(), $lostReason);
        } catch (DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        if ($moved) {
            Notification::make()->title($lead->reference.' → '.$stage->name)->success()->send();
        }
    }

    /** @return array<string, string> */
    public function assigneeOptions(): array
    {
        return ['' => 'Toți responsabilii', 'me' => 'Doar ale mele', 'none' => 'Nealocate'] + array_map('strval', CrmForm::users());
    }

    protected function baseQuery(): Builder
    {
        return Lead::query()
            ->when($this->assignee === 'me', fn (Builder $q) => $q->where('assigned_to', auth()->id()))
            ->when($this->assignee === 'none', fn (Builder $q) => $q->whereNull('assigned_to'))
            ->when(ctype_digit($this->assignee), fn (Builder $q) => $q->where('assigned_to', (int) $this->assignee));
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $stages = PipelineStage::query()->ordered()->get();

        $totals = $this->baseQuery()->toBase()
            ->selectRaw('pipeline_stage_id, COUNT(*) as total, COALESCE(SUM(estimated_value), 0) as value')
            ->groupBy('pipeline_stage_id')->get()->keyBy('pipeline_stage_id');

        $columns = $stages->map(fn (PipelineStage $stage): array => [
            'stage' => $stage,
            'total' => (int) ($totals[$stage->getKey()]->total ?? 0),
            'value' => (float) ($totals[$stage->getKey()]->value ?? 0),
            // one bounded query per column (≈ a dozen stages); closed stages show the most recent cards
            'leads' => $this->baseQuery()->where('pipeline_stage_id', $stage->getKey())
                ->with(['customer', 'assignee', 'service', 'vehicle'])
                ->orderByDesc($stage->is_won || $stage->is_lost ? 'closed_at' : 'created_at')->orderByDesc('id')
                ->limit(self::PER_COLUMN)->get(),
        ]);

        return [
            'columns' => $columns,
            'stageOptions' => $stages->pluck('name', 'id')->all(),
            'canMove' => $this->canMove(),
        ];
    }
}
