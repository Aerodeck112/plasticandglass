<?php

namespace App\Filament\Resources\Cms;

use App\Filament\Resources\Cms\Components\MediaPicker;
use App\Filament\Resources\Cms\Support\CmsTable;
use App\Models\Slide;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class SlideResource extends CmsResource
{
    public const LINK_RULE = 'regex:/^(https?:\/\/|\/|#|tel:|mailto:)[^\s]*$/i';

    public const LINK_MESSAGE = 'Introduceți un URL complet (https://…), o cale care începe cu „/”, o ancoră (#…), tel: sau mailto:.';

    protected static ?string $model = Slide::class;

    protected static string $permissionModule = 'slides';

    protected static ?string $slug = 'cms/slides';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-play';

    protected static ?int $navigationSort = 40;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $modelLabel = 'slide';

    protected static ?string $pluralModelLabel = 'slide-uri';

    protected static ?string $navigationLabel = 'Slideshow';

    public static function linkInput(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->maxLength(500)
            ->rule(self::LINK_RULE)
            ->validationMessages(['regex' => self::LINK_MESSAGE]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Text')->columns(2)->schema([
                TextInput::make('title')->label('Titlu')->required()->maxLength(255),
                TextInput::make('subtitle')->label('Subtitlu')->maxLength(255),
                Textarea::make('text')->label('Text')->rows(3)->maxLength(2000)->columnSpanFull(),
            ]),
            Section::make('Imagini')->columns(2)->schema([
                MediaPicker::make('media_id')
                    ->label('Imagine desktop')
                    ->folder('slideshow')
                    ->helperText('Format lat (ex.: 1920 × 800 px).'),
                MediaPicker::make('mobile_media_id')
                    ->label('Imagine mobil')
                    ->folder('slideshow')
                    ->helperText('Format vertical (ex.: 800 × 1000 px). Dacă lipsește se folosește imaginea desktop.'),
            ]),
            Section::make('Butoane și legături')->columns(2)->schema([
                TextInput::make('cta_label')->label('Buton principal – text')->maxLength(255)->requiredWith('cta_url'),
                self::linkInput('cta_url', 'Buton principal – link')->requiredWith('cta_label'),
                TextInput::make('secondary_cta_label')->label('Buton secundar – text')->maxLength(255)->requiredWith('secondary_cta_url'),
                self::linkInput('secondary_cta_url', 'Buton secundar – link')->requiredWith('secondary_cta_label'),
                Select::make('service_id')
                    ->label('Serviciu asociat')
                    ->relationship('service', 'title')
                    ->searchable()
                    ->preload()
                    ->placeholder('Niciunul')
                    ->helperText('Opțional: leagă slide-ul de pagina unui serviciu.'),
            ]),
            Section::make('Afișare')->columns(2)->schema([
                Toggle::make('is_active')->label('Activ')->default(true),
                TextInput::make('sort_order')->label('Ordine')->numeric()->integer()->default(0)->required(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                CmsTable::thumbnail('media', 'Desktop'),
                CmsTable::thumbnail('mobileMedia', 'Mobil'),
                TextColumn::make('title')->label('Titlu')->searchable()->wrap()
                    ->description(fn (Slide $record): ?string => $record->subtitle),
                TextColumn::make('service.title')->label('Serviciu')->toggleable(),
                IconColumn::make('is_active')->label('Activ')->boolean(),
                CmsTable::sortOrder(),
                CmsTable::updatedAt(),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->filters([TernaryFilter::make('is_active')->label('Activ')])
            ->recordActions([EditAction::make()])
            ->toolbarActions([CmsTable::bulkActions(self::class, 'is_active', 'Activează', 'Dezactivează')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => SlideResource\Pages\ListSlides::route('/'),
            'create' => SlideResource\Pages\CreateSlide::route('/create'),
            'edit' => SlideResource\Pages\EditSlide::route('/{record}/edit'),
        ];
    }
}
