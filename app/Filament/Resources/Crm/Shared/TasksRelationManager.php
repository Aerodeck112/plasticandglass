<?php

namespace App\Filament\Resources\Crm\Shared;

use App\Enums\Priority;
use App\Models\Task;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TasksRelationManager extends OwnedRelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $title = 'Sarcini';

    protected static ?string $modelLabel = 'sarcină';

    protected static ?string $pluralModelLabel = 'sarcini';

    public function form(Schema $schema): Schema
    {
        return $schema->components(self::taskFormComponents())->columns(2);
    }

    /** @return array<int, Component> */
    public static function taskFormComponents(): array
    {
        return [
            TextInput::make('title')->label('Titlu')->required()->maxLength(255)->columnSpanFull(),
            Textarea::make('description')->label('Descriere')->rows(3)->columnSpanFull(),
            Select::make('assigned_to')->label('Responsabil')->options(fn (): array => self::userOptions())
                ->default(fn () => auth()->id())->searchable(),
            DateTimePicker::make('due_at')->label('Termen')->seconds(false)->displayFormat('d.m.Y H:i'),
            Select::make('priority')->label('Prioritate')->options(Priority::options())->default(Priority::Normal->value)->required(),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title')
            ->defaultSort('due_at')
            ->columns([
                IconColumn::make('completed_at')->label('Finalizată')->boolean()->state(fn (Task $record): bool => $record->isCompleted()),
                TextColumn::make('title')->label('Titlu')->wrap()->description(fn (Task $record): ?string => $record->description),
                TextColumn::make('assignee.name')->label('Responsabil')->placeholder('–'),
                TextColumn::make('due_at')->label('Termen')->dateTime('d.m.Y H:i')->placeholder('–')
                    ->color(fn (Task $record): ?string => $record->isOverdue() ? 'danger' : null),
                TextColumn::make('priority')->label('Prioritate')->badge(),
            ])
            ->headerActions([
                CreateAction::make()->label('Adaugă sarcină')
                    ->mutateDataUsing(fn (array $data): array => $data + ['created_by' => auth()->id()]),
            ])
            ->recordActions([
                Action::make('complete')->label('Finalizează')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (Task $record): bool => ! $record->isCompleted())
                    ->authorize(fn (): bool => $this->getAuthorizationResponse('update')->allowed())
                    ->action(fn (Task $record) => $record->complete()),
                Action::make('reopen')->label('Redeschide')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                    ->visible(fn (Task $record): bool => $record->isCompleted())
                    ->authorize(fn (): bool => $this->getAuthorizationResponse('update')->allowed())
                    ->action(fn (Task $record) => $record->forceFill(['completed_at' => null])->save()),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
