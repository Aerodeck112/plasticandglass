<?php

namespace App\Filament\Resources\Cms;

use App\Enums\ServiceAnimation;
use App\Filament\Resources\Cms\Components\MediaPicker;
use App\Filament\Resources\Cms\Support\CmsFields;
use App\Filament\Resources\Cms\Support\CmsTable;
use App\Models\Service;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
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

class ServiceResource extends CmsResource
{
    protected static ?string $model = Service::class;

    protected static string $permissionModule = 'services';

    protected static ?string $slug = 'cms/services';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-wrench-screwdriver';

    protected static ?int $navigationSort = 20;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $modelLabel = 'serviciu';

    protected static ?string $pluralModelLabel = 'servicii';

    protected static ?string $navigationLabel = 'Servicii';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Tabs::make('service')->tabs([
                Tab::make('Prezentare')->icon('heroicon-o-wrench-screwdriver')->columns(2)->schema([
                    CmsFields::title(),
                    CmsFields::slug(),
                    TextInput::make('short_title')
                        ->label('Titlu scurt')
                        ->maxLength(255)
                        ->helperText('Folosit în meniuri și carduri, unde spațiul este redus.'),
                    TextInput::make('category')
                        ->label('Categorie')
                        ->maxLength(64)
                        ->datalist(fn (): array => Service::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category')->all())
                        ->helperText('Grupează serviciile în pagina „Servicii” (ex.: parbrize, caroserie).'),
                    Textarea::make('excerpt')
                        ->label('Rezumat')
                        ->rows(3)
                        ->maxLength(1000)
                        ->columnSpanFull(),
                    CmsFields::richText('body', 'Descriere detaliată'),
                ]),
                Tab::make('Imagine și animație')->icon('heroicon-o-photo')->columns(2)->schema([
                    MediaPicker::make('hero_media_id')
                        ->label('Imagine principală (hero)')
                        ->folder('servicii')
                        ->columnSpanFull(),
                    Select::make('animation')
                        ->label('Animație hero')
                        ->options(ServiceAnimation::class)
                        ->placeholder('Fără animație')
                        ->native(false),
                    TextInput::make('icon')
                        ->label('Pictogramă')
                        ->maxLength(64)
                        ->helperText('Cheia pictogramei din setul site-ului (ex.: windshield).'),
                ]),
                Tab::make('Pași, beneficii, întrebări')->icon('heroicon-o-list-bullet')->schema([
                    Repeater::make('process_steps')
                        ->label('Pașii procesului')
                        ->addActionLabel('Adaugă pas')
                        ->collapsible()
                        ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                        ->defaultItems(0)
                        ->schema([
                            TextInput::make('title')->label('Titlu pas')->required()->maxLength(255),
                            Textarea::make('description')->label('Descriere')->rows(2)->maxLength(1000),
                        ]),
                    Repeater::make('benefits')
                        ->label('Beneficii')
                        ->addActionLabel('Adaugă beneficiu')
                        ->collapsible()
                        ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                        ->defaultItems(0)
                        ->schema([
                            TextInput::make('title')->label('Titlu')->required()->maxLength(255),
                            Textarea::make('description')->label('Descriere')->rows(2)->maxLength(1000),
                        ]),
                    Repeater::make('faqs')
                        ->label('Întrebări frecvente ale serviciului')
                        ->addActionLabel('Adaugă întrebare')
                        ->collapsible()
                        ->itemLabel(fn (array $state): ?string => $state['question'] ?? null)
                        ->defaultItems(0)
                        ->schema([
                            TextInput::make('question')->label('Întrebare')->required()->maxLength(500),
                            Textarea::make('answer')->label('Răspuns')->required()->rows(3)->maxLength(5000),
                        ]),
                ]),
                Tab::make('Publicare')->icon('heroicon-o-eye')->schema([
                    Toggle::make('is_published')->label('Publicat'),
                    Toggle::make('show_on_home')->label('Afișează pe prima pagină'),
                    TextInput::make('sort_order')
                        ->label('Ordine de afișare')
                        ->numeric()
                        ->integer()
                        ->default(0)
                        ->required()
                        ->helperText('Valorile mai mici apar primele. Ordinea se poate schimba și prin tragere în listă.'),
                ]),
                CmsFields::seoTab(),
            ])->persistTabInQueryString(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                CmsTable::thumbnail('heroMedia'),
                TextColumn::make('title')->label('Titlu')->searchable()->sortable()->wrap()
                    ->description(fn (Service $record): string => '/'.$record->slug),
                TextColumn::make('category')->label('Categorie')->badge()->sortable()->toggleable(),
                TextColumn::make('animation')->label('Animație')->badge()->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('show_on_home')->label('Pe prima pagină')->boolean()->sortable(),
                IconColumn::make('is_published')->label('Publicat')->boolean()->sortable(),
                CmsTable::sortOrder(),
                CmsTable::updatedAt(),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->filters([
                TernaryFilter::make('is_published')->label('Publicat'),
                TernaryFilter::make('show_on_home')->label('Pe prima pagină'),
                SelectFilter::make('category')->label('Categorie')
                    ->options(fn (): array => Service::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category', 'category')->all()),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([CmsTable::bulkActions(self::class, 'is_published')]);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['title', 'short_title', 'slug'];
    }

    public static function getPages(): array
    {
        return [
            'index' => ServiceResource\Pages\ListServices::route('/'),
            'create' => ServiceResource\Pages\CreateService::route('/create'),
            'edit' => ServiceResource\Pages\EditService::route('/{record}/edit'),
        ];
    }
}
