<?php

namespace App\Filament\Pages\Crm;

use App\Filament\Resources\Crm\Shared\TasksRelationManager;
use App\Models\Task;
use App\Services\Crm\Support\RecordLink;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Sarcinile mele": the signed-in user's own tasks (assigned to them). Strictly personal – the query is always
 * scoped to auth()->id(), so no other user's tasks can be listed or changed from here.
 */
class MyTasks extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'crm/sarcinile-mele';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static string|\UnitEnum|null $navigationGroup = 'CRM';

    protected static ?int $navigationSort = 80;

    protected static ?string $navigationLabel = 'Sarcinile mele';

    protected static ?string $title = 'Sarcinile mele';

    protected string $view = 'filament.crm.pages.my-tasks';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('dashboard.view');
    }

    public static function getNavigationBadge(): ?string
    {
        $overdue = Task::query()->overdue()->where('assigned_to', auth()->id())->count();

        return $overdue > 0 ? (string) $overdue : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Sarcini întârziate';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Task::query()->where('assigned_to', auth()->id())->with('taskable'))
            ->defaultSort(fn (Builder $query): Builder => $query
                ->orderByRaw('CASE WHEN completed_at IS NULL THEN 0 ELSE 1 END')
                ->orderByRaw('CASE WHEN due_at IS NULL THEN 1 ELSE 0 END')->orderBy('due_at'))
            ->emptyStateHeading('Nu aveți sarcini')
            ->emptyStateDescription('Sarcinile care vă sunt alocate din solicitări, dosare sau comenzi apar aici.')
            ->columns([
                TextColumn::make('title')->label('Sarcină')->searchable()->wrap()
                    ->description(fn (Task $record): ?string => $record->description),
                TextColumn::make('related')->label('Legată de')->placeholder('–')
                    ->state(fn (Task $record): ?string => RecordLink::label($record->taskable))
                    ->url(fn (Task $record): ?string => RecordLink::url($record->taskable)),
                TextColumn::make('priority')->label('Prioritate')->badge(),
                TextColumn::make('due_at')->label('Termen')->dateTime('d.m.Y H:i')->placeholder('fără termen')->sortable()
                    ->color(fn (Task $record): ?string => $record->isOverdue() ? 'danger' : null)
                    ->description(fn (Task $record): ?string => $record->isOverdue() ? 'Întârziată' : null),
                TextColumn::make('completed_at')->label('Finalizată la')->dateTime('d.m.Y H:i')->placeholder('–'),
            ])
            ->filters([
                SelectFilter::make('state')->label('Stare')
                    ->options(['open' => 'Deschise', 'overdue' => 'Întârziate', 'done' => 'Finalizate'])
                    ->default('open')
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'open' => $query->whereNull('completed_at'),
                        'overdue' => $query->whereNull('completed_at')->whereNotNull('due_at')->where('due_at', '<', now()),
                        'done' => $query->whereNotNull('completed_at'),
                        default => $query,
                    }),
            ])
            ->headerActions([
                CreateAction::make()->label('Sarcină nouă')->model(Task::class)
                    ->schema(TasksRelationManager::taskFormComponents())
                    ->mutateDataUsing(fn (array $data): array => array_merge($data, ['created_by' => auth()->id()]))
                    ->createAnother(false),
            ])
            ->recordActions([
                Action::make('complete')->label('Finalizează')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (Task $record): bool => ! $record->isCompleted())
                    ->action(fn (Task $record) => $record->complete()),
                Action::make('reopen')->label('Redeschide')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                    ->visible(fn (Task $record): bool => $record->isCompleted())
                    ->action(fn (Task $record) => $record->forceFill(['completed_at' => null])->save()),
                EditAction::make()->schema(TasksRelationManager::taskFormComponents()),
            ]);
    }
}
