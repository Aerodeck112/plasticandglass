<?php

namespace App\Filament\Resources\Ai;

use App\Models\AiKnowledgeEntry;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Bază de cunoștințe: what the assistants are allowed to answer from (only published entries are used).
 */
class AiKnowledgeEntryResource extends Resource
{
    use \App\Support\Filament\SentenceCaseLabels;

    protected static ?string $model = AiKnowledgeEntry::class;

    protected static ?string $slug = 'ai/baza-de-cunostinte';

    protected static string|UnitEnum|null $navigationGroup = 'Asistent AI';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    protected static ?int $navigationSort = 20;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $modelLabel = 'intrare';

    protected static ?string $pluralModelLabel = 'intrări';

    protected static ?string $navigationLabel = 'Bază de cunoștințe';

    public static function userCan(string $ability): bool
    {
        $user = Filament::auth()->user();

        return $user !== null && $user->can('ai_knowledge.'.$ability);
    }

    public static function canViewAny(): bool
    {
        return static::userCan('view');
    }

    public static function canCreate(): bool
    {
        return static::userCan('create');
    }

    public static function canEdit(Model $record): bool
    {
        return static::userCan('update');
    }

    public static function canDelete(Model $record): bool
    {
        return static::userCan('delete');
    }

    public static function canDeleteAny(): bool
    {
        return static::userCan('delete');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Conținut')->columns(2)->schema([
                TextInput::make('title')->label('Titlu')->required()->maxLength(255),
                TextInput::make('category')
                    ->label('Categorie')
                    ->maxLength(64)
                    ->datalist(fn (): array => AiKnowledgeEntry::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category')->all()),
                Textarea::make('content')
                    ->label('Text')
                    ->required()
                    ->rows(14)
                    ->maxLength(20000)
                    ->helperText('Text simplu. Asistentul răspunde doar din intrările publicate – nu introduceți prețuri, termene sau garanții pe care nu doriți să le comunice.')
                    ->columnSpanFull(),
                TextInput::make('keywords')
                    ->label('Cuvinte-cheie')
                    ->maxLength(500)
                    ->helperText('Opțional: termeni după care vizitatorii caută acest subiect, separați prin spațiu.')
                    ->columnSpanFull(),
            ]),
            Section::make('Publicare')->columns(3)->schema([
                Toggle::make('is_published')
                    ->label('Publicată')
                    ->helperText('Doar intrările publicate sunt folosite de asistent.'),
                Toggle::make('needs_review')
                    ->label('Necesită verificare')
                    ->helperText('Debifați după ce ați verificat și adaptat textul.'),
                TextInput::make('sort_order')->label('Ordine')->numeric()->integer()->default(0)->minValue(0)->maxValue(100000),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label('Titlu')->searchable()->wrap()
                    ->description(fn (AiKnowledgeEntry $record): string => mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $record->content))), 0, 110, '…')),
                TextColumn::make('category')->label('Categorie')->badge()->color('gray')->sortable(),
                TextColumn::make('source')
                    ->label('Proveniență')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => __('ai.knowledge.sources.'.($state ?: 'manual')))
                    ->color(fn (?string $state): string => match ($state) {
                        'site' => 'info',
                        'seed' => 'warning',
                        default => 'gray',
                    }),
                IconColumn::make('is_published')->label('Publicată')->boolean(),
                IconColumn::make('needs_review')
                    ->label('De verificat')
                    ->boolean()
                    ->trueIcon('heroicon-o-exclamation-triangle')
                    ->trueColor('warning')
                    ->falseIcon('heroicon-o-check')
                    ->falseColor('gray'),
                TextColumn::make('sort_order')->label('Ordine')->sortable()->toggleable(),
                TextColumn::make('updated_at')->label('Actualizată')->dateTime('d.m.Y H:i')->sortable()->toggleable(),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order', fn (): bool => static::userCan('update'))
            ->filters([
                TernaryFilter::make('is_published')->label('Publicată'),
                TernaryFilter::make('needs_review')->label('Necesită verificare'),
                SelectFilter::make('source')->label('Proveniență')->options([
                    'manual' => __('ai.knowledge.sources.manual'),
                    'seed' => __('ai.knowledge.sources.seed'),
                    'site' => __('ai.knowledge.sources.site'),
                ]),
            ])
            ->recordActions([
                Action::make('publish')
                    ->label(fn (AiKnowledgeEntry $record): string => $record->is_published ? 'Retrage' : 'Publică')
                    ->icon(fn (AiKnowledgeEntry $record): string => $record->is_published ? 'heroicon-o-eye-slash' : 'heroicon-o-eye')
                    ->color(fn (AiKnowledgeEntry $record): string => $record->is_published ? 'gray' : 'success')
                    ->visible(fn (): bool => static::userCan('update'))
                    ->authorize(fn (): bool => static::userCan('update'))
                    ->requiresConfirmation(fn (AiKnowledgeEntry $record): bool => ! $record->is_published && $record->needs_review)
                    ->modalDescription('Intrarea este marcată „necesită verificare”. Publicați-o doar dacă ați citit și adaptat textul: asistentul îl va folosi în răspunsuri.')
                    ->action(function (AiKnowledgeEntry $record): void {
                        $record->update([
                            'is_published' => ! $record->is_published,
                            'needs_review' => $record->is_published ? $record->needs_review : false,
                            'updated_by' => Filament::auth()->id(),
                        ]);
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('unpublish')
                        ->label('Retrage')
                        ->icon('heroicon-o-eye-slash')
                        ->visible(fn (): bool => static::userCan('update'))
                        ->authorize(fn (): bool => static::userCan('update'))
                        ->action(fn (Collection $records) => $records->each->update(['is_published' => false]))
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => AiKnowledgeEntryResource\Pages\ListAiKnowledgeEntries::route('/'),
            'create' => AiKnowledgeEntryResource\Pages\CreateAiKnowledgeEntry::route('/create'),
            'edit' => AiKnowledgeEntryResource\Pages\EditAiKnowledgeEntry::route('/{record}/edit'),
        ];
    }
}
