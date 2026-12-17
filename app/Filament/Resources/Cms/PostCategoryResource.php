<?php

namespace App\Filament\Resources\Cms;

use App\Filament\Resources\Cms\Support\CmsFields;
use App\Filament\Resources\Cms\Support\CmsTable;
use App\Models\PostCategory;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PostCategoryResource extends CmsResource
{
    protected static ?string $model = PostCategory::class;

    protected static string $permissionModule = 'blog';

    protected static ?string $slug = 'cms/blog-categories';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static ?int $navigationSort = 111;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'categorie de blog';

    protected static ?string $pluralModelLabel = 'categorii de blog';

    protected static ?string $navigationLabel = 'Blog – categorii';

    protected static bool $isGloballySearchable = false;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            CmsFields::title('name', 'Denumire'),
            CmsFields::slug(),
            Textarea::make('description')->label('Descriere')->rows(3)->maxLength(2000)->columnSpanFull(),
            TextInput::make('sort_order')->label('Ordine')->numeric()->integer()->default(0)->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Denumire')->searchable()->sortable()
                    ->description(fn (PostCategory $record): string => $record->slug),
                TextColumn::make('posts_count')->label('Articole')->counts('posts')->sortable(),
                CmsTable::sortOrder(),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->recordActions([EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => PostCategoryResource\Pages\ListPostCategories::route('/'),
            'create' => PostCategoryResource\Pages\CreatePostCategory::route('/create'),
            'edit' => PostCategoryResource\Pages\EditPostCategory::route('/{record}/edit'),
        ];
    }
}
