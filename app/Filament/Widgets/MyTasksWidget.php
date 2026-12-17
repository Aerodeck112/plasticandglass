<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Crm\MyTasks;
use App\Models\Task;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * The signed-in user's open tasks, overdue first.
 */
class MyTasksWidget extends TableWidget
{
    protected static bool $isDiscovered = false;

    protected static ?int $sort = 50;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = auth()->user();

        return (bool) $user?->can('dashboard.view');
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Sarcinile mele și termene depășite')
            ->query(fn (): Builder => Task::query()->open()->where('assigned_to', auth()->id())
                ->orderByRaw('CASE WHEN due_at IS NULL THEN 1 ELSE 0 END')->orderBy('due_at'))
            ->paginated([5])
            ->emptyStateHeading('Nu aveți sarcini deschise')
            ->columns([
                TextColumn::make('title')->label('Sarcină')->wrap(),
                TextColumn::make('priority')->label('Prioritate')->badge(),
                TextColumn::make('due_at')->label('Termen')->dateTime('d.m.Y H:i')->placeholder('fără termen')
                    ->color(fn (Task $record): ?string => $record->isOverdue() ? 'danger' : null)
                    ->description(fn (Task $record): ?string => $record->isOverdue() ? 'Întârziată' : null),
            ])
            ->headerActions([
                Action::make('all')->label('Toate sarcinile mele')->url(fn (): string => MyTasks::getUrl())->link(),
            ])
            ->recordActions([
                Action::make('complete')->label('Finalizează')->icon('heroicon-o-check')->color('success')
                    ->authorize(fn (Task $record): bool => (int) $record->assigned_to === (int) auth()->id())
                    ->action(fn (Task $record) => $record->complete()),
            ]);
    }
}
