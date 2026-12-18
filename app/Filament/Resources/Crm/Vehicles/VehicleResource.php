<?php

namespace App\Filament\Resources\Crm\Vehicles;

use App\Filament\Resources\Crm\Concerns\CrmForm;
use App\Filament\Resources\Crm\Concerns\HasModuleAuthorization;
use App\Filament\Resources\Crm\Customers\CustomerResource;
use App\Filament\Resources\Crm\Shared\AttachmentsPanel;
use App\Filament\Resources\Crm\Shared\NotesRelationManager;
use App\Models\Vehicle;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Collection;

class VehicleResource extends Resource
{
    use \App\Support\Filament\SentenceCaseLabels;

    use HasModuleAuthorization;

    /** VIN: exactly 17 characters, letters I, O and Q are never used. */
    public const VIN_REGEX = '/^[A-HJ-NPR-Z0-9]{17}$/';

    protected static ?string $model = Vehicle::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static string|\UnitEnum|null $navigationGroup = 'CRM';

    protected static ?int $navigationSort = 30;

    protected static ?string $modelLabel = 'autovehicul';

    protected static ?string $pluralModelLabel = 'autovehicule';

    protected static ?string $navigationLabel = 'Autovehicule';

    protected static ?string $recordTitleAttribute = 'plate';

    public static function permissionModule(): string
    {
        return 'vehicles';
    }

    /** @return array<int, Component> */
    public static function vehicleFields(): array
    {
        return [
            TextInput::make('plate')->label('Număr de înmatriculare')->maxLength(16)
                ->dehydrateStateUsing(fn (?string $state): ?string => Vehicle::normalizePlate($state))
                ->helperText('Se salvează normalizat: majuscule, fără spații sau cratime (ex. B123ABC).'),
            TextInput::make('vin')->label('Serie șasiu (VIN)')->maxLength(32)
                ->dehydrateStateUsing(fn (?string $state): ?string => Vehicle::normalizeVin($state))
                ->rule(fn (?Model $record) => function (string $attribute, $value, \Closure $fail) use ($record): void {
                    $vin = Vehicle::normalizeVin((string) $value);
                    if ($vin === null) {
                        return;
                    }
                    if (! preg_match(self::VIN_REGEX, $vin)) {
                        $fail('Seria de șasiu (VIN) trebuie să aibă exact 17 caractere și nu poate conține literele I, O sau Q.');

                        return;
                    }
                    // a VIN identifies exactly one vehicle
                    $existing = Vehicle::query()->where('vin', $vin)
                        ->when($record instanceof Vehicle, fn ($q) => $q->whereKeyNot($record->getKey()))->first();
                    if ($existing) {
                        $fail('Există deja un autovehicul cu această serie de șasiu: '.$existing->label.'.');
                    }
                }),
            TextInput::make('make')->label('Marcă')->maxLength(64),
            TextInput::make('model')->label('Model')->maxLength(64),
            TextInput::make('year')->label('An fabricație')->numeric()->integer()->minValue(1950)->maxValue((int) date('Y') + 1),
            TextInput::make('color')->label('Culoare')->maxLength(64),
            TextInput::make('fuel')->label('Combustibil')->maxLength(32)->datalist(['benzină', 'motorină', 'hibrid', 'electric', 'GPL']),
            TextInput::make('engine')->label('Motorizare')->maxLength(64),
            TextInput::make('mileage')->label('Kilometraj')->numeric()->integer()->minValue(0)->maxValue(9999999),
            Textarea::make('notes')->label('Observații')->rows(3)->columnSpanFull(),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Autovehicul')->columns(3)->schema([
                CrmForm::customerSelect()->label('Proprietar (client)')->columnSpanFull(),
                ...self::vehicleFields(),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Autovehicul')->columns(4)->schema([
                TextEntry::make('plate')->label('Nr. înmatriculare')->weight('bold')->placeholder('–')->copyable(),
                TextEntry::make('vin')->label('Serie șasiu (VIN)')->placeholder('–')->copyable(),
                TextEntry::make('make')->label('Marcă')->placeholder('–'),
                TextEntry::make('model')->label('Model')->placeholder('–'),
                TextEntry::make('year')->label('An')->placeholder('–'),
                TextEntry::make('color')->label('Culoare')->placeholder('–'),
                TextEntry::make('fuel')->label('Combustibil')->placeholder('–'),
                TextEntry::make('engine')->label('Motorizare')->placeholder('–'),
                TextEntry::make('mileage')->label('Kilometraj')->placeholder('–')->formatStateUsing(fn ($state): string => number_format((int) $state, 0, ',', '.').' km'),
                TextEntry::make('customer.display_name')->label('Proprietar')->placeholder('–')
                    ->url(fn (Vehicle $record): ?string => $record->customer && auth()->user()?->can('customers.view')
                        ? CustomerResource::getUrl('view', ['record' => $record->customer]) : null),
                TextEntry::make('notes')->label('Observații')->placeholder('–')->columnSpan(2),
            ]),
            Livewire::make(AttachmentsPanel::class, ['heading' => 'Fotografii și documente'])->key('vehicle-attachments')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('customer'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('plate')->label('Nr. înmatriculare')->weight('bold')->placeholder('–')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('plate', 'like', '%'.(Vehicle::normalizePlate($search) ?? $search).'%')),
                TextColumn::make('vin')->label('VIN')->placeholder('–')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->orWhere('vin', 'like', '%'.(Vehicle::normalizeVin($search) ?? $search).'%')),
                TextColumn::make('make')->label('Marcă')->searchable()->placeholder('–'),
                TextColumn::make('model')->label('Model')->searchable()->placeholder('–'),
                TextColumn::make('year')->label('An')->placeholder('–')->sortable(),
                TextColumn::make('customer.display_name')->label('Proprietar')->placeholder('–'),
                TextColumn::make('created_at')->label('Adăugat')->dateTime('d.m.Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([TrashedFilter::make()])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\InterventionsRelationManager::class,
            NotesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListVehicles::route('/'),
            'create' => Pages\CreateVehicle::route('/create'),
            'view' => Pages\ViewVehicle::route('/{record}'),
            'edit' => Pages\EditVehicle::route('/{record}/edit'),
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['plate', 'vin', 'make', 'model'];
    }

    public static function getGlobalSearchResults(string $search): Collection
    {
        // plates / VINs are stored normalised – fall back to the normalised form ("B 123 ABC" finds B123ABC)
        $results = parent::getGlobalSearchResults($search);
        $normalized = Vehicle::normalizePlate($search);

        return $results->isEmpty() && $normalized !== null && $normalized !== $search
            ? parent::getGlobalSearchResults($normalized)
            : $results;
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record->label;
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return array_filter(['VIN' => $record->vin, 'Proprietar' => $record->customer?->display_name]);
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->whereNull('deleted_at')->with('customer');
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return static::getUrl('view', ['record' => $record]);
    }
}
