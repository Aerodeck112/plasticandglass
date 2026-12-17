<?php

namespace App\Filament\Pages\Crm;

use App\Services\Crm\Api\ApiToken;
use App\Support\Permissions;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * REST API tokens. Users with `settings.manage` see and revoke every token; everybody else only their own.
 * The plain token is displayed exactly once, right after creation – only its sha256 hash is stored.
 */
class ApiTokens extends Page implements HasTable
{
    use InteractsWithTable;

    /** Permissions a token may be limited to (the API never exposes more than these). */
    public const ABILITIES = [
        'leads.view' => 'Solicitări – citire',
        'leads.create' => 'Solicitări – creare',
        'leads.update' => 'Solicitări – schimbare etapă',
        'customers.view' => 'Clienți – citire',
        'vehicles.view' => 'Autovehicule – citire',
        'quotes.view' => 'Oferte – citire',
        'appointments.view' => 'Programări – citire',
        'appointments.create' => 'Programări – creare',
        'claims.view' => 'Dosare de daună – citire',
    ];

    protected static ?string $slug = 'crm/api-tokens';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-key';

    protected static string|\UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?int $navigationSort = 90;

    protected static ?string $navigationLabel = 'Tokenuri API';

    protected static ?string $title = 'Tokenuri API (REST v1)';

    protected string $view = 'filament.crm.pages.api-tokens';

    /** Plain token of the row created in this request (never persisted, cleared on the next action). */
    public ?string $plainToken = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        // any back-office user who can read at least one API-exposed module, or an administrator
        return $user !== null && ($user->can('settings.manage') || collect(array_keys(self::ABILITIES))->contains(fn (string $p): bool => $user->can($p)));
    }

    protected function seesAll(): bool
    {
        return (bool) auth()->user()?->can('settings.manage');
    }

    public function dismissToken(): void
    {
        $this->plainToken = null;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => ApiToken::query()->with('user')
                ->when(! $this->seesAll(), fn (Builder $q) => $q->where('user_id', auth()->id())))
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('Niciun token API')
            ->emptyStateDescription('Creați un token pentru a conecta o aplicație externă la API-ul REST.')
            ->columns([
                TextColumn::make('name')->label('Nume')->searchable(),
                TextColumn::make('user.name')->label('Utilizator')->visible(fn (): bool => $this->seesAll()),
                TextColumn::make('abilities')->label('Drepturi')->badge()
                    ->state(fn (ApiToken $record): array => array_map(
                        fn (string $a): string => $a === '*' ? 'toate drepturile utilizatorului' : (self::ABILITIES[$a] ?? $a),
                        (array) ($record->abilities ?? ['*']),
                    )),
                TextColumn::make('last_used_at')->label('Ultima folosire')->dateTime('d.m.Y H:i')->placeholder('niciodată'),
                TextColumn::make('expires_at')->label('Expiră la')->dateTime('d.m.Y')->placeholder('nu expiră')
                    ->color(fn (ApiToken $record): ?string => $record->isExpired() ? 'danger' : null),
                TextColumn::make('created_at')->label('Creat la')->dateTime('d.m.Y H:i'),
            ])
            ->headerActions([
                Action::make('create')->label('Token nou')->icon('heroicon-o-plus')
                    ->modalHeading('Token API nou')
                    ->modalDescription('Tokenul acționează în numele dumneavoastră și nu poate depăși drepturile contului. Va fi afișat o singură dată.')
                    ->schema([
                        TextInput::make('name')->label('Nume (ex. aplicația care îl folosește)')->required()->maxLength(100),
                        CheckboxList::make('abilities')->label('Drepturi permise')->columns(2)
                            ->options(fn (): array => array_filter(self::ABILITIES, fn (string $p): bool => (bool) auth()->user()?->can($p), ARRAY_FILTER_USE_KEY))
                            ->required()->minItems(1)
                            ->helperText('Sunt listate doar drepturile pe care le aveți.'),
                        DatePicker::make('expires_at')->label('Expiră la (opțional)')->minDate(now()->addDay()->startOfDay())->native(false)->displayFormat('d.m.Y'),
                    ])
                    ->action(function (array $data): void {
                        $user = auth()->user();
                        // never trust the submitted list: keep only known abilities the user really holds
                        $abilities = array_values(array_filter((array) $data['abilities'],
                            fn ($a): bool => is_string($a) && isset(self::ABILITIES[$a]) && $user->can($a)));

                        if ($abilities === []) {
                            Notification::make()->title('Alegeți cel puțin un drept.')->danger()->send();

                            return;
                        }

                        [$token, $plain] = ApiToken::issue($user, $data['name'], $abilities,
                            filled($data['expires_at'] ?? null) ? CarbonImmutable::parse($data['expires_at'])->endOfDay() : null);

                        audit('api_token.created', null, ['token_id' => $token->getKey(), 'name' => $token->name, 'abilities' => $abilities]);
                        $this->plainToken = $plain;
                    }),
            ])
            ->recordActions([
                Action::make('revoke')->label('Revocă')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                    ->modalDescription('Aplicațiile care folosesc acest token nu vor mai avea acces. Acțiunea nu poate fi anulată.')
                    ->authorize(fn (ApiToken $record): bool => $this->seesAll() || (int) $record->user_id === (int) auth()->id())
                    ->action(function (ApiToken $record): void {
                        audit('api_token.revoked', null, ['token_id' => $record->getKey(), 'name' => $record->name, 'user_id' => $record->user_id]);
                        $record->delete();
                        $this->plainToken = null;
                        Notification::make()->title('Tokenul a fost revocat.')->success()->send();
                    }),
            ]);
    }
}
