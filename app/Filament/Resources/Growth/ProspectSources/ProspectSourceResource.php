<?php

namespace App\Filament\Resources\Growth\ProspectSources;

use App\Enums\ProspectSourceType;
use App\Filament\Resources\Growth\Concerns\GrowthAuthorization;
use App\Models\ProspectSource;
use App\Services\Prospecting\Connectors\ConnectorRegistry;
use App\Services\Prospecting\Connectors\JsonApiConnector;
use App\Services\Prospecting\Http\FetchException;
use App\Services\Prospecting\ProspectCandidate;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

/**
 * Creștere → Surse prospecte: where the prospecting engine is allowed to look. Nothing is hard-coded – an admin
 * supplies public pages the company may use, or an official / licensed API. Every source starts disabled.
 */
class ProspectSourceResource extends Resource
{
    use \App\Support\Filament\SentenceCaseLabels;

    use GrowthAuthorization;

    protected static ?string $model = ProspectSource::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-circle-stack';

    protected static string|\UnitEnum|null $navigationGroup = 'Creștere';

    protected static ?int $navigationSort = 11;

    protected static ?string $modelLabel = 'sursă de prospecte';

    protected static ?string $pluralModelLabel = 'surse de prospecte';

    protected static ?string $navigationLabel = 'Surse prospecte';

    protected static ?string $recordTitleAttribute = 'name';

    public const MAPPING_LABELS = [
        'company_name' => 'Denumire companie',
        'legal_name' => 'Denumire juridică',
        'cui' => 'CUI',
        'website' => 'Site web',
        'industry' => 'Domeniu de activitate',
        'locality' => 'Localitate',
        'county' => 'Județ',
        'address' => 'Adresă',
        'general_email' => 'E-mail general',
        'phone' => 'Telefon',
    ];

    public static function permissionModule(): string
    {
        return 'prospects';
    }

    public static function form(Schema $schema): Schema
    {
        $is = fn (ProspectSourceType $type): \Closure => fn (Get $get): bool => self::typeOf($get('type')) === $type;

        $mapping = [];

        foreach (ProspectCandidate::FIELDS as $field) {
            $mapping[] = TextInput::make('config.mapping.'.$field)->label(self::MAPPING_LABELS[$field])->maxLength(120)
                ->required($field === 'company_name')
                ->placeholder($field === 'company_name' ? 'name' : null);
        }

        return $schema->components([
            Section::make('Sursă')->columns(2)->schema([
                TextInput::make('name')->label('Denumire')->required()->maxLength(255),
                TextInput::make('key')->label('Cheie internă')->required()->maxLength(64)->alphaDash()->unique(ignoreRecord: true)
                    ->helperText('Identificator scurt, fără spații (de exemplu „lista-membri-cci”). Apare la fiecare prospect ca proveniență.'),
                Select::make('type')->label('Tip')->required()->live()
                    ->options(ProspectSourceType::options())
                    ->disabledOn('edit')
                    ->helperText('Tipul nu poate fi schimbat după creare.'),
            ]),

            Section::make('Site-uri ale companiilor')
                ->description('Adresele site-urilor proprii ale unor companii pe care doriți să le verificați. De pe fiecare site se citesc cel mult 3 pagini publice, cu respectarea robots.txt; se colectează doar date la nivel de companie.')
                ->visible($is(ProspectSourceType::Website))
                ->schema([
                    Textarea::make('config.urls')->label('Adrese (una pe linie)')->rows(6)->required()->maxLength(20000),
                ]),

            Section::make('Pagini cu liste publice')
                ->description('Pagini publice pe care aveți dreptul să le folosiți (de exemplu lista membrilor unei asociații). Verificați termenii de utilizare ai site-ului. robots.txt este respectat întotdeauna, iar căutarea Google sau alte motoare de căutare nu pot fi folosite ca sursă.')
                ->visible($is(ProspectSourceType::Directory))
                ->columns(2)
                ->schema([
                    Textarea::make('config.pages')->label('Adresele paginilor (una pe linie)')->rows(4)->required()->maxLength(20000)->columnSpanFull(),
                    Select::make('config.mode')->label('Mod de extragere')->required()->live()->default('selectors')
                        ->options(['selectors' => 'Selectori CSS simpli', 'regex' => 'Expresie regulată']),
                    TextInput::make('config.item_selector')->label('Selector element (o companie)')->maxLength(200)->placeholder('.member')
                        ->visible(fn (Get $get): bool => $get('config.mode') !== 'regex')->required(fn (Get $get): bool => $get('config.mode') !== 'regex'),
                    TextInput::make('config.name_selector')->label('Selector denumire')->maxLength(200)->placeholder('h3')
                        ->visible(fn (Get $get): bool => $get('config.mode') !== 'regex')->required(fn (Get $get): bool => $get('config.mode') !== 'regex'),
                    TextInput::make('config.link_selector')->label('Selector link către site (opțional)')->maxLength(200)->placeholder('a.website')
                        ->visible(fn (Get $get): bool => $get('config.mode') !== 'regex'),
                    TextInput::make('config.locality_selector')->label('Selector localitate (opțional)')->maxLength(200)
                        ->visible(fn (Get $get): bool => $get('config.mode') !== 'regex'),
                    TextInput::make('config.item_regex')->label('Expresie regulată')->maxLength(500)->columnSpanFull()
                        ->placeholder('~<li>(?<name>[^<]+)</li>~u')
                        ->helperText('Trebuie să conțină grupul (?<name>…); opțional (?<link>…) și (?<locality>…).')
                        ->visible(fn (Get $get): bool => $get('config.mode') === 'regex')->required(fn (Get $get): bool => $get('config.mode') === 'regex'),
                    TextInput::make('config.default_locality')->label('Localitate implicită')->maxLength(128)
                        ->helperText('Completați doar dacă toate companiile din listă sunt din aceeași localitate.'),
                    TextInput::make('config.default_county')->label('Județ implicit')->maxLength(128),
                    TextInput::make('config.default_industry')->label('Domeniu implicit')->maxLength(255),
                ]),

            Section::make('API oficial / licențiat (JSON)')
                ->description('Pentru un furnizor de date cu care compania are un acord. Cheia de acces este stocată criptat și nu mai este afișată după salvare.')
                ->visible($is(ProspectSourceType::Api))
                ->columns(2)
                ->schema([
                    TextInput::make('config.endpoint')->label('Adresa API (https)')->required()->url()->startsWith('https://')->maxLength(500)->columnSpanFull(),
                    KeyValue::make('config.query')->label('Parametri de interogare')->keyLabel('Parametru')->valueLabel('Valoare')->columnSpanFull(),
                    TextInput::make('config.auth_header_name')->label('Antet de autentificare')->maxLength(64)->placeholder('Authorization')
                        ->regex('/^[A-Za-z0-9\-]+$/'),
                    TextInput::make('auth_secret')->label('Valoarea antetului (cheia de acces)')->password()->autocomplete('new-password')->maxLength(2000)
                        ->placeholder(fn (?ProspectSource $record): string => filled($record?->config['auth_header_value'] ?? null) ? 'O valoare este salvată – lăsați gol pentru a o păstra' : 'Nicio valoare salvată'),
                    TextInput::make('config.items_path')->label('Calea către lista de companii')->maxLength(120)->placeholder('data.items')
                        ->helperText('Notație cu punct. Gol = răspunsul este direct lista.'),
                    Select::make('config.pagination.type')->label('Paginare')->default('none')->live()
                        ->options(['none' => 'Fără paginare', 'page' => 'Număr de pagină', 'next_url' => 'Adresa paginii următoare în răspuns']),
                    TextInput::make('config.pagination.param')->label('Parametrul de pagină')->maxLength(32)->placeholder('page')
                        ->visible(fn (Get $get): bool => $get('config.pagination.type') === 'page'),
                    TextInput::make('config.pagination.start')->label('Prima pagină')->numeric()->integer()->minValue(0)->maxValue(1000)
                        ->visible(fn (Get $get): bool => $get('config.pagination.type') === 'page'),
                    TextInput::make('config.pagination.next_path')->label('Calea către adresa următoare')->maxLength(120)->placeholder('links.next')
                        ->visible(fn (Get $get): bool => $get('config.pagination.type') === 'next_url'),
                    TextInput::make('config.pagination.max_pages')->label('Număr maxim de pagini pe rulare')->numeric()->integer()->minValue(1)->maxValue(20)
                        ->visible(fn (Get $get): bool => in_array($get('config.pagination.type'), ['page', 'next_url'], true)),
                    Section::make('Corespondența câmpurilor')
                        ->description('Calea (notație cu punct) din fiecare element către valoarea respectivă. Se preiau doar date la nivel de companie; adresele de e-mail nominale sunt ignorate automat.')
                        ->columns(2)->columnSpanFull()->schema($mapping),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Denumire')->searchable()->sortable()->description(fn (ProspectSource $record): string => $record->key),
                TextColumn::make('type')->label('Tip')->badge(),
                IconColumn::make('is_enabled')->label('Activă')->boolean(),
                TextColumn::make('last_run_at')->label('Ultima interogare')->dateTime('d.m.Y H:i')->placeholder('niciodată')->sortable(),
            ])
            ->recordActions([
                self::testAction(),
                self::toggleAction(),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function testAction(): Action
    {
        return Action::make('test')->label('Testează')->icon('heroicon-o-signal')->color('gray')
            ->authorize(fn (): bool => self::userCan('update'))
            ->requiresConfirmation()
            ->modalDescription('Se face o singură interogare de probă către sursă (cu respectarea robots.txt și a limitelor). Nu se salvează niciun prospect.')
            ->action(function (ProspectSource $record): void {
                $errors = self::configErrors($record->type, (array) $record->config);

                if ($errors !== []) {
                    Notification::make()->title('Configurație incompletă')->body(implode(' ', $errors))->danger()->send();

                    return;
                }

                try {
                    $result = app(ConnectorRegistry::class)->for($record->type)->test($record);
                } catch (FetchException $e) {
                    Notification::make()->title('Testul a eșuat')->body($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()
                    ->title($result->ok ? 'Test reușit' : 'Testul a eșuat')
                    ->body(trim($result->message.($result->sample !== [] ? ' Exemple: '.implode(', ', array_slice($result->sample, 0, 5)).'.' : '')))
                    ->status($result->ok ? 'success' : 'danger')
                    ->persistent()
                    ->send();
            });
    }

    public static function toggleAction(): Action
    {
        return Action::make('toggle')
            ->label(fn (ProspectSource $record): string => $record->is_enabled ? 'Dezactivează' : 'Activează')
            ->icon(fn (ProspectSource $record): string => $record->is_enabled ? 'heroicon-o-pause-circle' : 'heroicon-o-play-circle')
            ->color(fn (ProspectSource $record): string => $record->is_enabled ? 'gray' : 'success')
            ->authorize(fn (): bool => self::userCan('approve'))
            ->requiresConfirmation()
            ->modalDescription(fn (ProspectSource $record): string => $record->is_enabled
                ? 'Sursa nu va mai fi interogată la rulările următoare.'
                : 'Confirmați că aveți dreptul să folosiți această sursă (termeni de utilizare, licență API). Sursa va fi interogată la rulările de prospectare, cu respectarea robots.txt și a limitelor configurate.')
            ->action(function (ProspectSource $record): void {
                if (! $record->is_enabled) {
                    $errors = self::configErrors($record->type, (array) $record->config);

                    if ($errors !== []) {
                        Notification::make()->title('Sursa nu poate fi activată')->body(implode(' ', $errors))->danger()->send();

                        return;
                    }
                }

                $record->update(['is_enabled' => ! $record->is_enabled]);
                audit($record->is_enabled ? 'prospect_source.enabled' : 'prospect_source.disabled', $record);

                Notification::make()->title($record->is_enabled ? 'Sursa a fost activată.' : 'Sursa a fost dezactivată.')->success()->send();
            });
    }

    public static function typeOf(mixed $type): ?ProspectSourceType
    {
        return $type instanceof ProspectSourceType ? $type : ProspectSourceType::tryFrom((string) $type);
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<int, string>
     */
    public static function configErrors(ProspectSourceType $type, array $config): array
    {
        $registry = app(ConnectorRegistry::class);

        return $registry->has($type) ? $registry->for($type)->validateConfig($config) : [];
    }

    /**
     * Form state for an existing record: the encrypted secret never reaches the browser; lists become lines.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function stateFromRecord(array $data): array
    {
        $config = (array) ($data['config'] ?? []);
        unset($config['auth_header_value']);

        foreach (['urls', 'pages'] as $key) {
            if (is_array($config[$key] ?? null)) {
                $config[$key] = implode("\n", array_filter($config[$key], 'is_string'));
            }
        }

        $data['config'] = $config;
        $data['auth_secret'] = null;

        return $data;
    }

    /**
     * Record attributes from the form state: validates the connector config, encrypts a newly typed secret and
     * keeps the stored one when the field was left empty.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function attributesFromState(array $data, ?ProspectSource $record = null): array
    {
        $type = $record?->type ?? self::typeOf($data['type'] ?? null) ?? ProspectSourceType::Manual;
        $config = (array) ($data['config'] ?? []);
        $secret = $data['auth_secret'] ?? null;
        unset($data['auth_secret'], $config['auth_header_value']);

        foreach (['urls', 'pages'] as $key) {
            if (array_key_exists($key, $config)) {
                $config[$key] = array_values(array_filter(array_map('trim', preg_split('/[\r\n]+/', (string) (is_array($config[$key]) ? implode("\n", $config[$key]) : $config[$key])) ?: []), fn (string $v) => $v !== ''));
            }
        }

        if ($type === ProspectSourceType::Api) {
            $config['auth_header_value'] = filled($secret)
                ? JsonApiConnector::encryptSecret((string) $secret)
                : ($record?->config['auth_header_value'] ?? null);
            $config['mapping'] = array_filter((array) ($config['mapping'] ?? []), fn ($v) => filled($v));
            $config['query'] = array_filter((array) ($config['query'] ?? []), fn ($v, $k) => filled($k) && is_scalar($v), ARRAY_FILTER_USE_BOTH);
        }

        // Only the keys of the chosen type are stored.
        $config = match ($type) {
            ProspectSourceType::Website => array_intersect_key($config, array_flip(['urls'])),
            ProspectSourceType::Directory => array_intersect_key($config, array_flip(['pages', 'mode', 'item_selector', 'name_selector', 'link_selector', 'locality_selector', 'item_regex', 'default_locality', 'default_county', 'default_industry'])),
            ProspectSourceType::Api => array_intersect_key($config, array_flip(['endpoint', 'query', 'auth_header_name', 'auth_header_value', 'items_path', 'mapping', 'pagination'])),
            default => [],
        };

        $errors = self::configErrors($type, $config);

        if ($errors !== []) {
            throw ValidationException::withMessages(['data.name' => implode(' ', $errors)]);
        }

        $data['config'] = $config;
        $data['type'] = $type;

        return $data;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProspectSources::route('/'),
            'create' => Pages\CreateProspectSource::route('/create'),
            'edit' => Pages\EditProspectSource::route('/{record}/edit'),
        ];
    }
}
