<?php

namespace App\Filament\Resources\Cms;

use App\Filament\Resources\Cms\FormDefinitionResource\FieldTypes;
use App\Filament\Resources\Cms\FormDefinitionResource\SchemaCodec;
use App\Filament\Resources\Cms\Support\CmsTable;
use App\Models\FormDefinition;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/**
 * Editor of the public form definitions (steps → fields). See FormDefinitionResource\SchemaCodec for how the
 * editor state maps onto the stored JSON.
 */
class FormDefinitionResource extends CmsResource
{
    protected static ?string $model = FormDefinition::class;

    protected static string $permissionModule = 'forms';

    protected static ?string $slug = 'cms/forms';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?int $navigationSort = 130;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'formular';

    protected static ?string $pluralModelLabel = 'formulare';

    protected static ?string $navigationLabel = 'Formulare';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Tabs::make('form')->tabs([
                Tab::make('General')->icon('heroicon-o-cog-6-tooth')->columns(2)->schema([
                    TextInput::make('name')->label('Denumire')->required()->maxLength(255),
                    TextInput::make('key')
                        ->label('Cheie')
                        ->required()
                        ->maxLength(64)
                        ->regex('/^[a-z0-9][a-z0-9_-]*$/')
                        ->validationMessages(['regex' => 'Folosiți doar litere mici, cifre, „-” și „_”.'])
                        ->unique(ignoreRecord: true)
                        ->disabledOn('edit')
                        ->helperText('Identificatorul formularului în site (ex.: cerere-oferta). Nu se poate schimba după creare.'),
                    Textarea::make('description')->label('Descriere')->rows(2)->maxLength(2000)->columnSpanFull(),
                    Textarea::make('success_message')
                        ->label('Mesaj de succes')
                        ->rows(3)
                        ->maxLength(2000)
                        ->columnSpanFull()
                        ->helperText('Afișat vizitatorului după trimiterea formularului.'),
                    Toggle::make('is_active')
                        ->label('Activ')
                        ->default(true)
                        ->helperText('Un formular inactiv nu mai acceptă trimiteri.'),
                ]),
                Tab::make('Pași și câmpuri')->icon('heroicon-o-queue-list')->schema([
                    self::stepsRepeater(),
                ]),
                Tab::make('Setări')->icon('heroicon-o-adjustments-horizontal')->schema([
                    TextInput::make('settings_submit_label')->label('Textul butonului de trimitere')->maxLength(80),
                    Textarea::make('settings_submit_note')->label('Notă sub buton')->rows(2)->maxLength(500),
                    Textarea::make('settings_extra')
                        ->label('Setări avansate (JSON)')
                        ->rows(8)
                        ->json()
                        ->validationMessages(['json' => 'Setările avansate trebuie să fie un obiect JSON valid.'])
                        ->extraInputAttributes(['style' => 'font-family: monospace'])
                        ->helperText('Setări tehnice folosite de modulul de formulare (ex.: lead_type, duplicate_check, track_event). Modificați-le doar dacă știți ce fac.'),
                ]),
            ])->persistTabInQueryString(),
        ]);
    }

    public static function stepsRepeater(): Repeater
    {
        return Repeater::make('steps')
            ->label('Pași')
            ->addActionLabel('Adaugă pas')
            ->collapsible()
            ->minItems(1)
            ->itemLabel(fn (array $state): string => filled($state['title'] ?? null) ? (string) $state['title'] : 'Pas')
            ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                $names = [];

                foreach ((array) $value as $step) {
                    foreach ((array) ($step['fields'] ?? []) as $field) {
                        $names[] = (string) ($field['name'] ?? '');
                    }
                }

                $duplicates = array_keys(array_filter(array_count_values(array_filter($names)), fn (int $count): bool => $count > 1));

                if ($duplicates !== []) {
                    $fail('Numele câmpurilor trebuie să fie unice în tot formularul. Duplicate: '.implode(', ', $duplicates).'.');
                }
            })
            ->schema([
                Section::make()->columns(2)->schema([
                    TextInput::make('title')->label('Titlul pasului')->maxLength(255),
                    TextInput::make('hint')->label('Indicație')->maxLength(500),
                    Hidden::make('key'),
                    Hidden::make('_extra'),
                ]),
                Repeater::make('fields')
                    ->label('Câmpuri')
                    ->addActionLabel('Adaugă câmp')
                    ->collapsible()
                    ->collapsed()
                    ->minItems(1)
                    ->itemLabel(fn (array $state): string => trim(($state['label'] ?? '').' ('.(FieldTypes::TYPES[$state['type'] ?? ''] ?? ($state['type'] ?? '')).')'))
                    ->columns(2)
                    ->schema(self::fieldSchema()),
            ]);
    }

    /**
     * @return array<int, Component>
     */
    public static function fieldSchema(): array
    {
        $hasOptions = fn (Get $get): bool => in_array($get('type'), FieldTypes::WITH_OPTIONS, true);
        $isFile = fn (Get $get): bool => $get('type') === 'file';

        return [
            Select::make('type')->label('Tip')->options(FieldTypes::TYPES)->required()->default('text')->native(false)->live(),
            TextInput::make('label')->label('Etichetă')->required()->maxLength(500),
            TextInput::make('name')
                ->label('Nume tehnic')
                ->required()
                ->maxLength(41)
                ->regex('/^[a-z][a-z0-9_]{0,40}$/')
                ->validationMessages(['regex' => 'Începe cu literă mică; doar litere mici, cifre și „_” (cel mult 41 de caractere).'])
                ->helperText('Cheia sub care se salvează răspunsul (ex.: phone). Schimbarea ei poate afecta preluarea în CRM.'),
            Select::make('width')->label('Lățime')->options(['full' => 'Întreagă', 'half' => 'Jumătate'])->default('full')->native(false),
            Toggle::make('required')->label('Obligatoriu')->inline(false),
            TextInput::make('placeholder')->label('Text ajutător în câmp (placeholder)')->maxLength(255),
            TextInput::make('help')->label('Explicație sub câmp')->maxLength(500)->columnSpanFull(),

            Section::make('Opțiuni')->visible($hasOptions)->columnSpanFull()->schema([
                Select::make('options_source')
                    ->label('Sursa opțiunilor')
                    ->options(FieldTypes::OPTION_SOURCES)
                    ->placeholder('Lista de mai jos')
                    ->helperText('Cu „Serviciile publicate”, lista de mai jos este folosită doar cât timp nu există servicii publicate.'),
                Repeater::make('options')
                    ->label('Opțiuni')
                    ->addActionLabel('Adaugă opțiune')
                    ->defaultItems(0)
                    ->columns(2)
                    ->requiredWithout('options_source')
                    ->schema([
                        TextInput::make('value')->label('Valoare')->required()->maxLength(255),
                        TextInput::make('label')->label('Etichetă afișată')->maxLength(255),
                        Hidden::make('_extra'),
                    ]),
            ]),

            Section::make('Fișiere')->visible($isFile)->columnSpanFull()->columns(2)->schema([
                CheckboxList::make('accept')->label('Tipuri acceptate')->options(FieldTypes::ACCEPT)->default(['image'])->required()->columns(2)->columnSpanFull(),
                TextInput::make('min_files')->label('Număr minim de fișiere')->numeric()->integer()->minValue(0)->maxValue(20),
                TextInput::make('max_files')->label('Număr maxim de fișiere')->numeric()->integer()->minValue(1)->maxValue(20),
                TextInput::make('max_size_mb')->label('Mărime maximă per fișier (MB)')->numeric()->integer()->minValue(1)->maxValue(25),
            ]),

            Section::make('Condiții')->columnSpanFull()->columns(2)->collapsed()->schema([
                TextInput::make('show_if_field')
                    ->label('Afișează doar dacă câmpul…')
                    ->maxLength(41)
                    ->helperText('Numele tehnic al câmpului de care depinde.'),
                TagsInput::make('show_if_in')->label('…are una dintre valorile')->placeholder('Valoare + Enter')->requiredWith('show_if_field'),
                TextInput::make('required_if_field')->label('Obligatoriu doar dacă câmpul…')->maxLength(41),
                TagsInput::make('required_if_in')->label('…are una dintre valorile')->placeholder('Valoare + Enter')->requiredWith('required_if_field'),
            ]),

            Textarea::make('_extra')
                ->label('Proprietăți avansate (JSON)')
                ->rows(3)
                ->json()
                ->validationMessages(['json' => 'Proprietățile avansate trebuie să fie un obiect JSON valid.'])
                ->extraInputAttributes(['style' => 'font-family: monospace'])
                ->columnSpanFull()
                ->helperText('Chei suplimentare ale motorului de formulare (ex.: map, format, maxlength, autocomplete, category). Lăsați neschimbat dacă nu sunteți sigur.'),
        ];
    }

    /**
     * Model attributes → editor state.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toEditor(array $data): array
    {
        $settings = (array) ($data['settings'] ?? []);

        $data['steps'] = SchemaCodec::toForm((array) ($data['schema'] ?? []));
        $data['settings_submit_label'] = $settings['submit_label'] ?? null;
        $data['settings_submit_note'] = $settings['submit_note'] ?? null;
        $data['settings_extra'] = SchemaCodec::encode(array_diff_key($settings, array_flip(SchemaCodec::SETTING_KEYS)));

        unset($data['schema'], $data['settings']);

        return $data;
    }

    /**
     * Editor state → model attributes.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function fromEditor(array $data): array
    {
        $settings = SchemaCodec::decode($data['settings_extra'] ?? null);

        foreach (SchemaCodec::SETTING_KEYS as $key) {
            if (filled($data['settings_'.$key] ?? null)) {
                $settings[$key] = (string) $data['settings_'.$key];
            }
        }

        $data['schema'] = SchemaCodec::fromForm((array) ($data['steps'] ?? []));
        $data['settings'] = $settings ?: null;

        unset($data['steps'], $data['settings_submit_label'], $data['settings_submit_note'], $data['settings_extra']);

        return $data;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Denumire')->searchable()->sortable(),
                TextColumn::make('key')->label('Cheie')->badge()->searchable(),
                TextColumn::make('fields_count')->label('Câmpuri')
                    ->getStateUsing(fn (FormDefinition $record): int => count($record->fields())),
                TextColumn::make('submissions_count')->label('Trimiteri')->counts('submissions')->sortable(),
                IconColumn::make('is_active')->label('Activ')->boolean(),
                CmsTable::updatedAt(),
            ])
            ->defaultSort('name')
            ->filters([TernaryFilter::make('is_active')->label('Activ')])
            ->recordActions([EditAction::make()])
            ->toolbarActions([CmsTable::bulkActions(self::class, 'is_active', 'Activează', 'Dezactivează')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => FormDefinitionResource\Pages\ListFormDefinitions::route('/'),
            'create' => FormDefinitionResource\Pages\CreateFormDefinition::route('/create'),
            'edit' => FormDefinitionResource\Pages\EditFormDefinition::route('/{record}/edit'),
        ];
    }
}
