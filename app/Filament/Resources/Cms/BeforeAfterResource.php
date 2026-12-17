<?php

namespace App\Filament\Resources\Cms;

use App\Filament\Resources\Cms\Components\MediaPicker;
use App\Filament\Resources\Cms\Support\CmsTable;
use App\Models\BeforeAfter;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class BeforeAfterResource extends CmsResource
{
    protected static ?string $model = BeforeAfter::class;

    protected static string $permissionModule = 'before_after';

    protected static ?string $slug = 'cms/before-after';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?int $navigationSort = 100;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $modelLabel = 'comparație înainte/după';

    protected static ?string $pluralModelLabel = 'comparații înainte/după';

    protected static ?string $navigationLabel = 'Înainte / După';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('title')->label('Titlu')->required()->maxLength(255),
            Select::make('service_id')->label('Serviciu')->relationship('service', 'title')->searchable()->preload()->placeholder('Niciunul'),
            Textarea::make('description')->label('Descriere')->rows(3)->maxLength(2000)->columnSpanFull(),
            MediaPicker::make('before_media_id')->label('Imagine „înainte”')->required()->folder('inainte-dupa'),
            MediaPicker::make('after_media_id')->label('Imagine „după”')->required()->folder('inainte-dupa')->different('before_media_id')
                ->validationMessages(['different' => 'Imaginea „după” trebuie să fie diferită de imaginea „înainte”.']),
            Toggle::make('is_illustrative')
                ->label('Imagine ilustrativă')
                ->helperText('Bifați dacă imaginile NU provin dintr-o lucrare reală a atelierului. Pe site comparația va purta eticheta „Imagine ilustrativă”.')
                ->columnSpanFull(),
            TextInput::make('sort_order')->label('Ordine')->numeric()->integer()->default(0)->required(),
            Toggle::make('is_published')->label('Publicată')->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                CmsTable::thumbnail('beforeMedia', 'Înainte'),
                CmsTable::thumbnail('afterMedia', 'După'),
                TextColumn::make('title')->label('Titlu')->searchable()->wrap(),
                TextColumn::make('service.title')->label('Serviciu')->toggleable(),
                TextColumn::make('is_illustrative')->label('Tip')->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Imagine ilustrativă' : 'Lucrare reală')
                    ->color(fn (bool $state): string => $state ? 'warning' : 'success'),
                IconColumn::make('is_published')->label('Publicată')->boolean(),
                CmsTable::sortOrder(),
                CmsTable::updatedAt(),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->filters([
                TernaryFilter::make('is_published')->label('Publicată'),
                TernaryFilter::make('is_illustrative')->label('Imagine ilustrativă'),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([CmsTable::bulkActions(self::class, 'is_published')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => BeforeAfterResource\Pages\ListBeforeAfters::route('/'),
            'create' => BeforeAfterResource\Pages\CreateBeforeAfter::route('/create'),
            'edit' => BeforeAfterResource\Pages\EditBeforeAfter::route('/{record}/edit'),
        ];
    }
}
