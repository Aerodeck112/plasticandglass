<?php

namespace App\Filament\Resources\Cms;

use App\Filament\Resources\Cms\Components\MediaPicker;
use App\Filament\Resources\Cms\Support\CmsFields;
use App\Filament\Resources\Cms\Support\CmsTable;
use App\Models\PortfolioItem;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class PortfolioItemResource extends CmsResource
{
    protected static ?string $model = PortfolioItem::class;

    protected static string $permissionModule = 'portfolio';

    protected static ?string $slug = 'cms/portfolio';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-briefcase';

    protected static ?int $navigationSort = 90;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $modelLabel = 'lucrare';

    protected static ?string $pluralModelLabel = 'lucrări din portofoliu';

    protected static ?string $navigationLabel = 'Portofoliu';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Tabs::make('portfolio')->tabs([
                Tab::make('Lucrare')->icon('heroicon-o-briefcase')->columns(2)->schema([
                    CmsFields::title(),
                    CmsFields::slug(),
                    Select::make('service_id')->label('Serviciu')->relationship('service', 'title')->searchable()->preload()->placeholder('Niciunul'),
                    TextInput::make('vehicle_label')
                        ->label('Vehicul')
                        ->maxLength(255)
                        ->helperText('Ex.: marcă și model. Nu includeți numărul de înmatriculare sau date ale clientului.'),
                    DatePicker::make('completed_on')->label('Finalizată la')->maxDate(now()),
                    Toggle::make('is_published')->label('Publicată')->inline(false),
                    Textarea::make('summary')->label('Rezumat')->rows(3)->maxLength(1000)->columnSpanFull(),
                    CmsFields::richText('body', 'Descrierea lucrării'),
                ]),
                Tab::make('Imagini')->icon('heroicon-o-photo')->schema([
                    MediaPicker::make('cover_media_id')->label('Imagine de copertă')->folder('portofoliu'),
                    MediaPicker::make('gallery')
                        ->label('Galerie')
                        ->multiple()
                        ->folder('portofoliu')
                        ->helperText('Imaginile se afișează în ordinea în care au fost alese. Folosiți doar fotografii reale ale lucrării, fără numere de înmatriculare vizibile.'),
                ]),
                CmsFields::seoTab(),
            ])->persistTabInQueryString(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                CmsTable::thumbnail('coverMedia', 'Copertă'),
                TextColumn::make('title')->label('Titlu')->searchable()->sortable()->wrap()
                    ->description(fn (PortfolioItem $record): ?string => $record->vehicle_label),
                TextColumn::make('service.title')->label('Serviciu')->toggleable(),
                TextColumn::make('completed_on')->label('Finalizată')->date('d.m.Y')->sortable(),
                IconColumn::make('is_published')->label('Publicată')->boolean(),
                CmsTable::updatedAt(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                TernaryFilter::make('is_published')->label('Publicată'),
                SelectFilter::make('service_id')->label('Serviciu')->relationship('service', 'title'),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([CmsTable::bulkActions(self::class, 'is_published')]);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['title', 'vehicle_label'];
    }

    public static function getPages(): array
    {
        return [
            'index' => PortfolioItemResource\Pages\ListPortfolioItems::route('/'),
            'create' => PortfolioItemResource\Pages\CreatePortfolioItem::route('/create'),
            'edit' => PortfolioItemResource\Pages\EditPortfolioItem::route('/{record}/edit'),
        ];
    }
}
