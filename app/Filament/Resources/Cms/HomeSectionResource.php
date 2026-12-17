<?php

namespace App\Filament\Resources\Cms;

use App\Enums\ServiceAnimation;
use App\Filament\Resources\Cms\Components\MediaPicker;
use App\Filament\Resources\Cms\Support\CmsFields;
use App\Filament\Resources\Cms\Support\CmsTable;
use App\Models\Faq;
use App\Models\HomeSection;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/**
 * Home page sections. The `content` JSON shape per key follows docs/internal/HOME_SECTIONS_CONTRACT.md
 * (plain text values, {title,text,icon} items, optional CTA label + URL pairs).
 */
class HomeSectionResource extends CmsResource
{
    /** key => Romanian name of the section. */
    public const KEYS = [
        'services' => 'Servicii',
        'insurance' => 'Reparații prin asigurare',
        'interactive' => 'Mașina interactivă (animații)',
        'before_after' => 'Înainte / După',
        'workshop' => 'Atelierul',
        'process' => 'Cum lucrăm (pași)',
        'advantages' => 'Avantaje',
        'portfolio' => 'Portofoliu',
        'fleets' => 'Flote și companii',
        'reviews' => 'Recenzii',
        'faq' => 'Întrebări frecvente',
        'quick_quote' => 'Ofertă rapidă',
        'contact_map' => 'Contact și hartă',
    ];

    protected static ?string $model = HomeSection::class;

    protected static string $permissionModule = 'pages';

    protected static ?string $slug = 'cms/home-sections';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected static ?int $navigationSort = 60;

    protected static ?string $recordTitleAttribute = 'key';

    protected static ?string $modelLabel = 'secțiune homepage';

    protected static ?string $pluralModelLabel = 'secțiuni homepage';

    protected static ?string $navigationLabel = 'Secțiuni homepage';

    protected static bool $isGloballySearchable = false;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Secțiune')->columns(2)->schema([
                TextInput::make('key')
                    ->label('Cheie')
                    ->required()
                    ->maxLength(64)
                    ->regex('/^[a-z][a-z0-9_]*$/')
                    ->validationMessages(['regex' => 'Folosiți doar litere mici, cifre și „_”.'])
                    ->unique(ignoreRecord: true)
                    ->datalist(array_keys(self::KEYS))
                    ->live(onBlur: true)
                    ->disabledOn('edit')
                    ->helperText('Chei recunoscute de site: '.implode(', ', array_keys(self::KEYS)).'. Alte chei sunt ignorate de prima pagină.'),
                TextInput::make('sort_order')->label('Ordine')->numeric()->integer()->default(0)->required(),
                TextInput::make('title')
                    ->label('Titlu')
                    ->maxLength(255)
                    ->helperText('Dacă rămâne gol se folosește titlul implicit al secțiunii.'),
                Toggle::make('is_visible')->label('Vizibilă pe prima pagină')->default(true)->inline(false),
                Textarea::make('subtitle')->label('Subtitlu')->rows(2)->maxLength(500)->columnSpanFull(),
            ]),
            Section::make('Conținutul secțiunii')
                ->description('Text simplu (fără HTML). Un buton apare doar când are și text, și link.')
                ->schema([
                    // Exactly one editor is built for `content`, depending on the section key (re-rendered when the
                    // key changes): structured fields for a known key, key/value pairs for any other key.
                    Group::make(function (Get $get): array {
                        $key = (string) $get('key');

                        if (isset(self::KEYS[$key])) {
                            return [Group::make(self::contentFields($key))->statePath('content')->columns(2)];
                        }

                        return [
                            KeyValue::make('content')
                                ->label('Conținut (cheie → valoare)')
                                ->keyLabel('Cheie')
                                ->valueLabel('Valoare')
                                ->addActionLabel('Adaugă rând')
                                ->helperText('Cheie necunoscută de prima pagină: conținutul se editează ca perechi cheie/valoare.'),
                        ];
                    }),
                ]),
        ]);
    }

    /**
     * Structured fields of `content` for a known section key.
     *
     * @return array<int, Component>
     */
    public static function contentFields(string $key): array
    {
        $text = fn (): Textarea => Textarea::make('text')->label('Text')->rows(4)->maxLength(5000)->columnSpanFull();
        $items = fn (string $label = 'Elemente'): Component => CmsFields::items('items', $label)->columnSpanFull();
        $cta = fn (string $prefix = '', string $label = 'Buton'): array => [
            TextInput::make($prefix.'cta_label')->label($label.' – text')->maxLength(80),
            CmsFields::link($prefix.'cta_url', $label.' – link'),
        ];
        $limit = fn (int $default, int $max = 24): TextInput => TextInput::make('limit')
            ->label('Număr de elemente afișate')
            ->numeric()->integer()->minValue(1)->maxValue($max)
            ->placeholder((string) $default)
            ->helperText("Implicit: {$default}.");

        return match ($key) {
            'services' => $cta(label: 'Buton „toate serviciile”'),
            'insurance' => [
                $text(),
                $items('Etape / puncte'),
                ...$cta(label: 'Buton principal'),
                ...$cta('secondary_', 'Buton secundar'),
                Textarea::make('note')
                    ->label('Notă informativă')
                    ->rows(2)->maxLength(1000)->columnSpanFull()
                    ->helperText('Dacă rămâne goală se afișează nota implicită („în condițiile aplicabile fiecărui dosar de daună”). Nu promiteți acceptarea dosarelor.'),
            ],
            'interactive' => [
                CheckboxList::make('items')
                    ->label('Animații afișate')
                    ->options(ServiceAnimation::options())
                    ->columns(2)->columnSpanFull()
                    ->helperText('Fiecare filă duce la primul serviciu publicat care are animația respectivă. Fără nicio bifă se afișează toate.'),
            ],
            'before_after' => [$limit(3), ...$cta()],
            'workshop' => [
                $text(),
                MediaPicker::make('media_ids')
                    ->label('Fotografii din atelier')
                    ->multiple()->maxItems(5)->folder('atelier')->columnSpanFull()
                    ->helperText('Cel mult 5 fotografii reale ale atelierului.'),
                $items('Dotări / puncte'),
                ...$cta(),
            ],
            'process' => [$items('Pași (în ordine)')],
            'advantages' => [
                CmsFields::items('items', 'Avantaje')->columnSpanFull()
                    ->helperText('Doar afirmații verificabile – fără ani de experiență, garanții sau cifre neconfirmate.'),
            ],
            'portfolio' => [$limit(4), ...$cta()],
            'fleets' => [$text(), $items('Beneficii'), ...$cta(label: 'Buton principal'), ...$cta('secondary_', 'Buton secundar')],
            'reviews' => [
                $limit(6)->helperText('Implicit: 6. Se afișează doar recenziile publicate și verificate; fără recenzii, secțiunea este ascunsă.'),
            ],
            'faq' => [
                $limit(6),
                TextInput::make('category')
                    ->label('Categorie')
                    ->maxLength(64)
                    ->datalist(fn (): array => Faq::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category')->all())
                    ->helperText('Opțional: afișează doar întrebările generale din această categorie.'),
                ...$cta(),
            ],
            'quick_quote' => [$text(), $items('Puncte de încredere (lângă formular)')],
            'contact_map' => [
                $text()->helperText('Adresa, telefonul, programul și harta se preiau din Setări → Companie.'),
            ],
            default => [],
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('key')->label('Secțiune')->searchable()->badge()
                    ->formatStateUsing(fn (string $state): string => self::KEYS[$state] ?? $state)
                    ->description(fn (HomeSection $record): string => $record->key),
                TextColumn::make('title')->label('Titlu')->placeholder('(titlu implicit)')->wrap()->searchable(),
                ToggleColumn::make('is_visible')->label('Vizibilă')
                    ->disabled(fn (): bool => ! self::userCan('update')),
                CmsTable::sortOrder(),
                CmsTable::updatedAt(),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->filters([TernaryFilter::make('is_visible')->label('Vizibilă')])
            ->recordActions([EditAction::make()])
            ->toolbarActions([CmsTable::bulkActions(self::class, 'is_visible', 'Afișează', 'Ascunde')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => HomeSectionResource\Pages\ListHomeSections::route('/'),
            'create' => HomeSectionResource\Pages\CreateHomeSection::route('/create'),
            'edit' => HomeSectionResource\Pages\EditHomeSection::route('/{record}/edit'),
        ];
    }
}
