<?php

namespace App\Filament\Resources\Cms;

use App\Filament\Resources\Cms\Components\MediaPicker;
use App\Filament\Resources\Cms\Support\CmsFields;
use App\Filament\Resources\Cms\Support\CmsTable;
use App\Models\GalleryAlbum;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class GalleryAlbumResource extends CmsResource
{
    protected static ?string $model = GalleryAlbum::class;

    protected static string $permissionModule = 'gallery';

    protected static ?string $slug = 'cms/gallery';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-photo';

    protected static ?int $navigationSort = 80;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $modelLabel = 'album';

    protected static ?string $pluralModelLabel = 'albume';

    protected static ?string $navigationLabel = 'Galerie';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            CmsFields::title(),
            CmsFields::slug(),
            Textarea::make('description')->label('Descriere')->rows(3)->maxLength(2000)->columnSpanFull(),
            MediaPicker::make('cover_media_id')
                ->label('Imagine de copertă')
                ->folder('galerie')
                ->helperText('Dacă lipsește, site-ul folosește prima imagine din album.')
                ->columnSpanFull(),
            TextInput::make('sort_order')->label('Ordine')->numeric()->integer()->default(0)->required(),
            Toggle::make('is_published')->label('Publicat')->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                CmsTable::thumbnail('coverMedia', 'Copertă'),
                TextColumn::make('title')->label('Titlu')->searchable()->sortable()
                    ->description(fn (GalleryAlbum $record): string => '/'.$record->slug),
                TextColumn::make('items_count')->label('Imagini')->counts('items')->sortable(),
                IconColumn::make('is_published')->label('Publicat')->boolean(),
                CmsTable::sortOrder(),
                CmsTable::updatedAt(),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->filters([TernaryFilter::make('is_published')->label('Publicat')])
            ->recordActions([EditAction::make()])
            ->toolbarActions([CmsTable::bulkActions(self::class, 'is_published')]);
    }

    public static function getRelations(): array
    {
        return [GalleryAlbumResource\RelationManagers\ItemsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => GalleryAlbumResource\Pages\ListGalleryAlbums::route('/'),
            'create' => GalleryAlbumResource\Pages\CreateGalleryAlbum::route('/create'),
            'edit' => GalleryAlbumResource\Pages\EditGalleryAlbum::route('/{record}/edit'),
        ];
    }
}
