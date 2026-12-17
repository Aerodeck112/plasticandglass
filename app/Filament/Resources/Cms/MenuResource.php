<?php

namespace App\Filament\Resources\Cms;

use App\Filament\Resources\Cms\Support\CmsTable;
use App\Models\Menu;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class MenuResource extends CmsResource
{
    protected static ?string $model = Menu::class;

    protected static string $permissionModule = 'menus';

    protected static ?string $slug = 'cms/menus';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bars-3';

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'meniu';

    protected static ?string $pluralModelLabel = 'meniuri';

    protected static ?string $navigationLabel = 'Meniuri';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Denumire')->required()->maxLength(255),
            TextInput::make('key')
                ->label('Cheie')
                ->required()
                ->maxLength(64)
                ->regex('/^[a-z0-9][a-z0-9_-]*$/')
                ->validationMessages(['regex' => 'Folosiți doar litere mici, cifre, „-” și „_”.'])
                ->unique(ignoreRecord: true)
                ->disabledOn('edit')
                ->helperText('Identificatorul folosit de șabloanele site-ului (main, footer-1, footer-2, footer-legal). Nu se poate schimba după creare.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Denumire')->searchable()->sortable(),
                TextColumn::make('key')->label('Cheie')->badge()->searchable(),
                TextColumn::make('all_items_count')->label('Elemente')->counts('allItems'),
                CmsTable::updatedAt(),
            ])
            ->defaultSort('id')
            ->recordActions([EditAction::make()->label('Editează elementele')])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getRelations(): array
    {
        return [MenuResource\RelationManagers\ItemsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => MenuResource\Pages\ListMenus::route('/'),
            'create' => MenuResource\Pages\CreateMenu::route('/create'),
            'edit' => MenuResource\Pages\EditMenu::route('/{record}/edit'),
        ];
    }
}
