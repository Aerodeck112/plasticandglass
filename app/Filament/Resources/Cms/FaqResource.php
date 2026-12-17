<?php

namespace App\Filament\Resources\Cms;

use App\Filament\Resources\Cms\Support\CmsFields;
use App\Filament\Resources\Cms\Support\CmsTable;
use App\Models\Faq;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class FaqResource extends CmsResource
{
    protected static ?string $model = Faq::class;

    protected static string $permissionModule = 'faqs';

    protected static ?string $slug = 'cms/faqs';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-question-mark-circle';

    protected static ?int $navigationSort = 70;

    protected static ?string $recordTitleAttribute = 'question';

    protected static ?string $modelLabel = 'întrebare';

    protected static ?string $pluralModelLabel = 'întrebări frecvente';

    protected static ?string $navigationLabel = 'Întrebări frecvente';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('question')->label('Întrebare')->required()->maxLength(500)->columnSpanFull(),
            CmsFields::richText('answer', 'Răspuns')->required()
                ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']]),
            TextInput::make('category')
                ->label('Categorie')
                ->maxLength(64)
                ->datalist(fn (): array => Faq::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category')->all()),
            Select::make('service_id')
                ->label('Serviciu')
                ->relationship('service', 'title')
                ->searchable()
                ->preload()
                ->placeholder('General (toate serviciile)'),
            TextInput::make('sort_order')->label('Ordine')->numeric()->integer()->default(0)->required(),
            Toggle::make('is_published')->label('Publicată')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('question')->label('Întrebare')->searchable()->wrap(),
                TextColumn::make('category')->label('Categorie')->badge()->sortable()->toggleable(),
                TextColumn::make('service.title')->label('Serviciu')->placeholder('General')->toggleable(),
                IconColumn::make('is_published')->label('Publicată')->boolean(),
                CmsTable::sortOrder(),
                CmsTable::updatedAt(),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->filters([
                TernaryFilter::make('is_published')->label('Publicată'),
                SelectFilter::make('service_id')->label('Serviciu')->relationship('service', 'title'),
                SelectFilter::make('category')->label('Categorie')
                    ->options(fn (): array => Faq::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category', 'category')->all()),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([CmsTable::bulkActions(self::class, 'is_published')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => FaqResource\Pages\ListFaqs::route('/'),
            'create' => FaqResource\Pages\CreateFaq::route('/create'),
            'edit' => FaqResource\Pages\EditFaq::route('/{record}/edit'),
        ];
    }
}
