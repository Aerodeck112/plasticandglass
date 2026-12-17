<?php

namespace App\Filament\Resources\Growth\Prospects\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class NotesRelationManager extends ProspectRelationManager
{
    protected static string $relationship = 'crmNotes';

    protected static ?string $title = 'Note interne';

    protected static ?string $modelLabel = 'notă';

    protected static ?string $pluralModelLabel = 'note';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Textarea::make('body')->label('Notă internă')->required()->rows(4)->maxLength(5000)->columnSpanFull(),
            Toggle::make('is_pinned')->label('Fixează sus'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->orderByDesc('is_pinned')->orderByDesc('id'))
            ->columns([
                IconColumn::make('is_pinned')->label('Fixată')->boolean(),
                TextColumn::make('body')->label('Notă')->wrap(),
                TextColumn::make('user.name')->label('Autor')->placeholder('–'),
                TextColumn::make('created_at')->label('Data')->dateTime('d.m.Y H:i'),
            ])
            ->headerActions([
                CreateAction::make()->label('Adaugă notă')
                    ->mutateDataUsing(fn (array $data): array => $data + ['user_id' => auth()->id()]),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
