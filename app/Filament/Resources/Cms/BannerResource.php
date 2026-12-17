<?php

namespace App\Filament\Resources\Cms;

use App\Filament\Resources\Cms\Components\MediaPicker;
use App\Filament\Resources\Cms\Support\CmsTable;
use App\Models\Banner;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class BannerResource extends CmsResource
{
    /** Known placements (the field also accepts a custom key used by a template). */
    public const PLACEMENTS = [
        'top-bar' => 'Bară de anunț (sus)',
        'home-top' => 'Prima pagină – sus',
        'home-middle' => 'Prima pagină – mijloc',
        'home-bottom' => 'Prima pagină – jos',
        'services' => 'Pagina de servicii',
        'blog' => 'Blog',
        'footer' => 'Subsol',
    ];

    protected static ?string $model = Banner::class;

    protected static string $permissionModule = 'banners';

    protected static ?string $slug = 'cms/banners';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static ?int $navigationSort = 50;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $modelLabel = 'banner';

    protected static ?string $pluralModelLabel = 'bannere';

    protected static ?string $navigationLabel = 'Bannere';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Conținut')->columns(2)->schema([
                TextInput::make('placement')
                    ->label('Poziție')
                    ->required()
                    ->maxLength(64)
                    ->regex('/^[a-z0-9][a-z0-9_-]*$/')
                    ->validationMessages(['regex' => 'Folosiți doar litere mici, cifre, „-” și „_”.'])
                    ->datalist(array_keys(self::PLACEMENTS))
                    ->helperText('Poziții standard: '.implode(', ', array_keys(self::PLACEMENTS)).'.'),
                TextInput::make('title')->label('Titlu')->maxLength(255),
                Textarea::make('text')->label('Text')->rows(3)->maxLength(2000)->columnSpanFull(),
                TextInput::make('cta_label')->label('Text buton')->maxLength(255)->requiredWith('cta_url'),
                SlideResource::linkInput('cta_url', 'Link buton')->requiredWith('cta_label'),
                MediaPicker::make('media_id')->label('Imagine')->folder('bannere')->columnSpanFull(),
            ]),
            Section::make('Afișare')->columns(2)->schema([
                DateTimePicker::make('starts_at')->label('Afișat de la')->seconds(false),
                DateTimePicker::make('ends_at')->label('Afișat până la')->seconds(false)->afterOrEqual('starts_at')
                    ->validationMessages(['after_or_equal' => 'Data de sfârșit trebuie să fie după data de început.']),
                Toggle::make('is_active')->label('Activ')->default(true),
                TextInput::make('sort_order')->label('Ordine')->numeric()->integer()->default(0)->required(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                CmsTable::thumbnail('media'),
                TextColumn::make('title')->label('Titlu')->searchable()->wrap()->placeholder('(fără titlu)'),
                TextColumn::make('placement')->label('Poziție')->badge()->sortable()
                    ->formatStateUsing(fn (string $state): string => self::PLACEMENTS[$state] ?? $state),
                TextColumn::make('starts_at')->label('De la')->dateTime(CmsTable::DATE_FORMAT)->sortable()->toggleable(),
                TextColumn::make('ends_at')->label('Până la')->dateTime(CmsTable::DATE_FORMAT)->sortable()->toggleable(),
                IconColumn::make('is_active')->label('Activ')->boolean(),
                CmsTable::sortOrder(),
                CmsTable::updatedAt(),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->filters([
                TernaryFilter::make('is_active')->label('Activ'),
                SelectFilter::make('placement')->label('Poziție')
                    ->options(fn (): array => Banner::query()->distinct()->orderBy('placement')->pluck('placement', 'placement')
                        ->map(fn (string $placement): string => self::PLACEMENTS[$placement] ?? $placement)->all()),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([CmsTable::bulkActions(self::class, 'is_active', 'Activează', 'Dezactivează')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => BannerResource\Pages\ListBanners::route('/'),
            'create' => BannerResource\Pages\CreateBanner::route('/create'),
            'edit' => BannerResource\Pages\EditBanner::route('/{record}/edit'),
        ];
    }
}
