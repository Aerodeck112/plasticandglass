<?php

namespace App\Filament\Resources\Crm\Customers;

use App\Enums\CustomerType;
use App\Enums\PreferredContact;
use App\Filament\Resources\Crm\Concerns\CrmForm;
use App\Filament\Resources\Crm\Concerns\HasModuleAuthorization;
use App\Filament\Resources\Crm\Shared\AttachmentsPanel;
use App\Filament\Resources\Crm\Shared\CustomerCommunicationsRelationManager;
use App\Filament\Resources\Crm\Shared\NotesRelationManager;
use App\Filament\Resources\Crm\Shared\TasksRelationManager;
use App\Models\ConsentLog;
use App\Models\Customer;
use App\Models\GdprRequest;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class CustomerResource extends Resource
{
    use \App\Support\Filament\SentenceCaseLabels;

    use HasModuleAuthorization;

    protected static ?string $model = Customer::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static string|\UnitEnum|null $navigationGroup = 'CRM';

    protected static ?int $navigationSort = 20;

    protected static ?string $modelLabel = 'client';

    protected static ?string $pluralModelLabel = 'clienți';

    protected static ?string $navigationLabel = 'Clienți';

    public static function permissionModule(): string
    {
        return 'customers';
    }

    public static function form(Schema $schema): Schema
    {
        $isCompany = fn (Get $get): bool => $get('type') === CustomerType::Company->value;

        return $schema->components([
            Section::make('Tip client')->schema([
                ToggleButtons::make('type')->label('Tip')->options(CustomerType::options())->inline()->required()
                    ->default(CustomerType::Person->value)->live(),
            ]),
            Section::make('Date firmă')->columns(3)->visible($isCompany)->schema([
                TextInput::make('company_name')->label('Denumire firmă')->required($isCompany)->maxLength(255),
                TextInput::make('cui')->label('CUI')->maxLength(32),
                TextInput::make('reg_com')->label('Nr. Reg. Com.')->maxLength(32),
            ]),
            Section::make(fn (Get $get): string => $isCompany($get) ? 'Persoană de contact' : 'Date personale')->columns(2)->schema([
                TextInput::make('first_name')->label('Prenume')->maxLength(255)->required(fn (Get $get): bool => ! $isCompany($get)),
                TextInput::make('last_name')->label('Nume')->maxLength(255),
            ]),
            Section::make('Contact')->columns(3)->schema([
                TextInput::make('email')->label('E-mail')->email()->maxLength(255),
                TextInput::make('phone')->label('Telefon')->tel()->maxLength(32),
                TextInput::make('phone_alt')->label('Telefon alternativ')->tel()->maxLength(32),
                Select::make('preferred_contact')->label('Contact preferat')->options(PreferredContact::options()),
                TextInput::make('address')->label('Adresă')->maxLength(500)->columnSpan(2),
                TextInput::make('city')->label('Localitate')->maxLength(128),
                TextInput::make('county')->label('Județ')->maxLength(128),
                TextInput::make('postal_code')->label('Cod poștal')->maxLength(16),
            ]),
            Section::make('Administrare')->columns(3)->schema([
                CrmForm::userSelect(),
                TextInput::make('source')->label('Sursă')->maxLength(64),
                Toggle::make('is_active')->label('Client activ')->default(true),
                Toggle::make('marketing_consent')->label('Acord pentru comunicări de marketing')
                    ->helperText('Bifați doar dacă există un acord explicit al clientului. Data acordului se înregistrează automat.'),
                Textarea::make('notes')->label('Observații')->rows(3)->columnSpanFull(),
            ]),
        ]);
    }

    /**
     * Keeps `marketing_consent_at` in sync and clears company-only fields for natural persons.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeData(array $data, ?Customer $existing = null): array
    {
        if (($data['type'] ?? null) !== CustomerType::Company->value) {
            $data['company_name'] = null;
            $data['cui'] = null;
            $data['reg_com'] = null;
        }

        $consent = (bool) ($data['marketing_consent'] ?? false);
        if ($consent && ! ($existing?->marketing_consent)) {
            $data['marketing_consent_at'] = now();
        } elseif (! $consent) {
            $data['marketing_consent_at'] = null;
        }

        return $data;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Client')->columns(4)->schema([
                TextEntry::make('display_name')->label('Nume')->weight('bold'),
                TextEntry::make('type')->label('Tip')->badge(),
                TextEntry::make('cui')->label('CUI')->visible(fn (Customer $record): bool => $record->isCompany())->placeholder('–'),
                TextEntry::make('reg_com')->label('Nr. Reg. Com.')->visible(fn (Customer $record): bool => $record->isCompany())->placeholder('–'),
                TextEntry::make('full_name')->label('Persoană de contact')->visible(fn (Customer $record): bool => $record->isCompany())->placeholder('–'),
                TextEntry::make('email')->label('E-mail')->placeholder('–')->copyable(),
                TextEntry::make('phone')->label('Telefon')->placeholder('–')
                    ->url(fn ($state): ?string => filled($state) ? 'tel:'.preg_replace('/[^0-9+]/', '', (string) $state) : null),
                TextEntry::make('phone_alt')->label('Telefon alternativ')->placeholder('–'),
                TextEntry::make('preferred_contact')->label('Contact preferat')->placeholder('–'),
                TextEntry::make('address')->label('Adresă')->placeholder('–')
                    ->state(fn (Customer $record): ?string => implode(', ', array_filter([$record->address, $record->city, $record->county, $record->postal_code])) ?: null)
                    ->columnSpan(2),
                TextEntry::make('assignee.name')->label('Responsabil')->placeholder('–'),
                TextEntry::make('is_active')->label('Stare')->badge()
                    ->formatStateUsing(fn ($state): string => $state ? 'Activ' : 'Inactiv')->color(fn ($state): string => $state ? 'success' : 'gray'),
                TextEntry::make('notes')->label('Observații')->placeholder('–')->columnSpanFull(),
            ]),
            Section::make('GDPR – informații rapide')->columns(4)->collapsible()->schema([
                TextEntry::make('marketing_consent')->label('Acord marketing')->badge()
                    ->formatStateUsing(fn ($state): string => $state ? 'Acordat' : 'Neacordat')->color(fn ($state): string => $state ? 'success' : 'gray'),
                TextEntry::make('marketing_consent_at')->label('Data acordului')->dateTime('d.m.Y H:i')->placeholder('–'),
                TextEntry::make('consent_logs')->label('Dovezi de consimțământ')
                    ->state(fn (Customer $record): string => (string) ConsentLog::query()
                        ->where(fn (Builder $q) => $q->where(fn (Builder $q) => $q->where('subject_type', $record->getMorphClass())->where('subject_id', $record->getKey()))
                            ->when($record->email, fn (Builder $q, $email) => $q->orWhere('email', $email)))->count()),
                TextEntry::make('gdpr_requests')->label('Cereri GDPR')
                    ->state(fn (Customer $record): string => (string) GdprRequest::query()->where('customer_id', $record->getKey())->count()),
                TextEntry::make('created_at')->label('Client din')->dateTime('d.m.Y'),
                TextEntry::make('source')->label('Sursa datelor')->placeholder('–'),
                TextEntry::make('anonymized_at')->label('Anonimizat la')->dateTime('d.m.Y H:i')->placeholder('Nu')->color('danger'),
            ]),
            Livewire::make(AttachmentsPanel::class, ['heading' => 'Documente'])->key('customer-attachments')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('assignee')->withCount(['vehicles', 'leads']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('display_name')->label('Nume')->weight('bold')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $q) => $q
                        ->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('company_name', 'like', "%{$search}%")->orWhere('cui', 'like', "%{$search}%"))),
                TextColumn::make('type')->label('Tip')->badge(),
                TextColumn::make('phone')->label('Telefon')->searchable()->placeholder('–'),
                TextColumn::make('email')->label('E-mail')->searchable()->placeholder('–'),
                TextColumn::make('city')->label('Localitate')->placeholder('–')->toggleable(),
                TextColumn::make('vehicles_count')->label('Auto')->alignEnd(),
                TextColumn::make('leads_count')->label('Solicitări')->alignEnd(),
                TextColumn::make('assignee.name')->label('Responsabil')->placeholder('–')->toggleable(),
                IconColumn::make('is_active')->label('Activ')->boolean(),
                TextColumn::make('created_at')->label('Creat')->dateTime('d.m.Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')->label('Tip')->options(CustomerType::options()),
                TernaryFilter::make('is_active')->label('Activ'),
                TernaryFilter::make('marketing_consent')->label('Acord marketing'),
                SelectFilter::make('assigned_to')->label('Responsabil')->options(fn (): array => CrmForm::users()),
                TrashedFilter::make(),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\LeadsRelationManager::class,
            RelationManagers\VehiclesRelationManager::class,
            RelationManagers\QuotesRelationManager::class,
            RelationManagers\WorkOrdersRelationManager::class,
            RelationManagers\ClaimsRelationManager::class,
            CustomerCommunicationsRelationManager::class,
            RelationManagers\PortalTokensRelationManager::class,
            NotesRelationManager::class,
            TasksRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCustomers::route('/'),
            'create' => Pages\CreateCustomer::route('/create'),
            'view' => Pages\ViewCustomer::route('/{record}'),
            'edit' => Pages\EditCustomer::route('/{record}/edit'),
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['first_name', 'last_name', 'company_name', 'email', 'phone', 'cui'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record->display_name;
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return array_filter(['Telefon' => $record->phone, 'E-mail' => $record->email]);
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->whereNull('deleted_at')->whereNull('anonymized_at');
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return static::getUrl('view', ['record' => $record]);
    }
}
