<?php

namespace App\Filament\Resources\Crm\Claims;

use App\Enums\ClaimStatus;
use App\Enums\DocumentExtractionStatus;
use App\Enums\InsuranceType;
use App\Filament\Resources\Crm\Concerns\CrmForm;
use App\Filament\Resources\Crm\Concerns\HasModuleAuthorization;
use App\Filament\Resources\Crm\Customers\CustomerResource;
use App\Filament\Resources\Crm\Shared\AttachmentsPanel;
use App\Filament\Resources\Crm\Shared\CommunicationsRelationManager;
use App\Filament\Resources\Crm\Shared\NotesRelationManager;
use App\Filament\Resources\Crm\Shared\TasksRelationManager;
use App\Models\Claim;
use App\Models\DocumentExtraction;
use App\Models\Insurer;
use App\Models\Vehicle;
use App\Services\Crm\Timeline;
use App\Support\Money;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\HtmlString;

class ClaimResource extends Resource
{
    use \App\Support\Filament\SentenceCaseLabels;

    use HasModuleAuthorization;

    protected static ?string $model = Claim::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shield-exclamation';

    protected static string|\UnitEnum|null $navigationGroup = 'Daune';

    protected static ?int $navigationSort = 10;

    protected static ?string $modelLabel = 'dosar de daună';

    protected static ?string $pluralModelLabel = 'dosare de daună';

    protected static ?string $navigationLabel = 'Dosare de daună';

    protected static ?string $recordTitleAttribute = 'number';

    public static function permissionModule(): string
    {
        return 'claims';
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Claim::query()->open()->whereNotNull('deadline_at')->where('deadline_at', '<', now())->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Dosare cu termen depășit';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Posibile dosare duplicate')
                ->visible(fn ($livewire): bool => (bool) ($livewire->duplicateHtml ?? null))
                ->schema([
                    Placeholder::make('duplicates')->hiddenLabel()->content(fn ($livewire): HtmlString => new HtmlString((string) ($livewire->duplicateHtml ?? ''))),
                    Checkbox::make('confirm_duplicate')->label('Am verificat dosarele de mai sus și confirm că acesta este un dosar distinct')->dehydrated(false),
                ]),
            Section::make('Client și autovehicul')->columns(2)->schema([
                Hidden::make('lead_id'),
                CrmForm::customerSelect(),
                CrmForm::vehicleSelect()->helperText('Seria de șasiu și numărul de înmatriculare se preiau din fișa autovehiculului.'),
            ]),
            Section::make('Asigurare')->columns(3)->schema([
                Select::make('insurance_type')->label('Tip asigurare')->options(InsuranceType::options())->required()->default(InsuranceType::RCA->value)
                    ->helperText('Determină lista documentelor obligatorii.'),
                Select::make('insurer_id')->label('Asigurător (din listă)')->searchable()->preload()->live()
                    ->options(fn (): array => Insurer::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                TextInput::make('insurer_name')->label('Asigurător (text liber)')->maxLength(255)
                    ->visible(fn (Get $get): bool => blank($get('insurer_id')))
                    ->helperText('Completați dacă asigurătorul nu este în listă.'),
                TextInput::make('insurer_claim_number')->label('Nr. dosar la asigurător')->maxLength(64),
                TextInput::make('policy_number')->label('Nr. poliță')->maxLength(64),
            ]),
            Section::make('Eveniment')->columns(2)->schema([
                DatePicker::make('event_date')->label('Data evenimentului')->displayFormat('d.m.Y')->maxDate(now()),
                Textarea::make('event_description')->label('Descrierea evenimentului')->rows(3)->columnSpanFull(),
                Textarea::make('guilty_party_details')->label('Date parte vinovată (RCA)')->rows(3)->columnSpanFull(),
            ]),
            Section::make('Gestionare')->columns(4)->schema([
                CrmForm::userSelect(),
                DateTimePicker::make('deadline_at')->label('Termen')->seconds(false)->displayFormat('d.m.Y H:i'),
                TextInput::make('estimated_value')->label('Valoare estimată (RON)')->numeric()->minValue(0)->maxValue(99999999),
                TextInput::make('approved_value')->label('Valoare aprobată (RON)')->numeric()->minValue(0)->maxValue(99999999),
                Textarea::make('notes')->label('Observații interne')->rows(3)->columnSpanFull(),
            ]),
        ]);
    }

    /**
     * Possible duplicates for the form data (same VIN / plate [+ event date] or same insurer claim number).
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, Claim>
     */
    public static function duplicatesFor(array $data, ?int $exceptId = null): Collection
    {
        $vehicle = filled($data['vehicle_id'] ?? null) ? Vehicle::withTrashed()->find($data['vehicle_id']) : null;

        return Claim::findPossibleDuplicates($vehicle?->vin, $vehicle?->plate, $data['insurer_claim_number'] ?? null, $data['event_date'] ?? null, $exceptId);
    }

    /** @param Collection<int, Claim> $duplicates */
    public static function duplicatesHtml(Collection $duplicates): string
    {
        $items = $duplicates->take(10)->map(function (Claim $claim): string {
            $label = e($claim->number).' – '.e($claim->status?->label() ?? '')
                .($claim->vehicle ? ' · '.e($claim->vehicle->label) : '')
                .($claim->event_date ? ' · eveniment '.e($claim->event_date->format('d.m.Y')) : '')
                .($claim->insurer_claim_number ? ' · dosar asigurător '.e($claim->insurer_claim_number) : '');

            return '<li><a href="'.e(static::getUrl('view', ['record' => $claim])).'" target="_blank" rel="noopener" style="text-decoration:underline;font-weight:600;">'.$label.'</a></li>';
        })->implode('');

        return '<p style="color:#b45309;font-weight:600;">Atenție: există dosare care par să privească același autovehicul / același eveniment sau același număr de dosar la asigurător.</p>'
            .'<ul style="margin:.5rem 0 0 1rem;list-style:disc;">'.$items.'</ul>';
    }

    public static function pendingExtraction(Claim $claim): ?DocumentExtraction
    {
        return DocumentExtraction::query()
            ->whereIn('attachment_id', $claim->attachments()->select('id'))
            ->whereIn('status', [DocumentExtractionStatus::Pending->value, DocumentExtractionStatus::Extracted->value, DocumentExtractionStatus::Failed->value])
            ->latest('id')->first();
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Dosar')->columns(4)->schema([
                TextEntry::make('number')->label('Număr dosar')->weight('bold')->copyable(),
                TextEntry::make('status')->label('Stare')->badge(),
                TextEntry::make('insurance_type')->label('Tip asigurare')->badge(),
                TextEntry::make('insurer')->label('Asigurător')->state(fn (Claim $record): ?string => $record->insurer_display_name)->placeholder('–'),
                TextEntry::make('insurer_claim_number')->label('Nr. dosar asigurător')->placeholder('–')->copyable(),
                TextEntry::make('policy_number')->label('Nr. poliță')->placeholder('–'),
                TextEntry::make('assignee.name')->label('Responsabil')->placeholder('Neatribuit'),
                TextEntry::make('deadline_at')->label('Termen')->dateTime('d.m.Y H:i')->placeholder('–')
                    ->color(fn (Claim $record): ?string => static::isOverdue($record) ? 'danger' : null)
                    ->suffix(fn (Claim $record): ?string => static::isOverdue($record) ? ' (depășit)' : null),
                TextEntry::make('estimated_value')->label('Valoare estimată')->formatStateUsing(fn ($state): string => Money::format($state))->placeholder('–'),
                TextEntry::make('approved_value')->label('Valoare aprobată')->formatStateUsing(fn ($state): string => Money::format($state))->placeholder('–'),
                TextEntry::make('lead.reference')->label('Lead')->placeholder('–'),
                TextEntry::make('created_at')->label('Deschis la')->dateTime('d.m.Y H:i'),
            ]),
            Section::make('Client și autovehicul')->columns(4)->schema([
                TextEntry::make('customer.display_name')->label('Client')->placeholder('–')
                    ->url(fn (Claim $record): ?string => $record->customer && auth()->user()?->can('customers.view')
                        ? CustomerResource::getUrl('view', ['record' => $record->customer]) : null),
                TextEntry::make('customer.phone')->label('Telefon')->placeholder('–'),
                TextEntry::make('vehicle.label')->label('Autovehicul')->placeholder('–'),
                TextEntry::make('vehicle.plate')->label('Nr. înmatriculare')->placeholder('–'),
                TextEntry::make('vehicle.vin')->label('Serie șasiu (VIN)')->placeholder('–')->copyable(),
            ]),
            Section::make('Eveniment')->columns(3)->collapsible()->schema([
                TextEntry::make('event_date')->label('Data evenimentului')->date('d.m.Y')->placeholder('–'),
                TextEntry::make('event_description')->label('Descriere')->placeholder('–')->columnSpan(2),
                TextEntry::make('guilty_party_details')->label('Date parte vinovată')->placeholder('–')->columnSpanFull(),
                TextEntry::make('notes')->label('Observații interne')->placeholder('–')->columnSpanFull(),
            ]),
            Livewire::make(AttachmentsPanel::class, ['heading' => 'Documente și fotografii', 'checklist' => true])->key('claim-attachments')->columnSpanFull(),
            Section::make('Istoric stări și modificări')->collapsible()->schema([
                View::make('filament.crm.timeline')->viewData(fn (Claim $record): array => ['entries' => Timeline::for($record)]),
            ]),
        ]);
    }

    public static function isOverdue(Claim $claim): bool
    {
        return $claim->deadline_at !== null && $claim->deadline_at->isPast()
            && ! in_array($claim->status, [ClaimStatus::Completed, ClaimStatus::Closed, ClaimStatus::Rejected], true);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'vehicle', 'insurer', 'assignee']))
            ->defaultSort('id', 'desc')
            ->recordClasses(fn (Claim $record): ?string => static::isOverdue($record) ? 'bg-danger-50 dark:bg-danger-950' : null)
            ->columns([
                TextColumn::make('number')->label('Număr')->searchable()->weight('bold')->sortable(),
                TextColumn::make('customer.display_name')->label('Client')->placeholder('–'),
                TextColumn::make('vehicle.plate')->label('Nr. înmatriculare')->placeholder('–')
                    ->description(fn (Claim $record): ?string => $record->vehicle?->vin),
                TextColumn::make('insurance_type')->label('Tip')->badge(),
                TextColumn::make('insurer')->label('Asigurător')->state(fn (Claim $record): ?string => $record->insurer_display_name)->placeholder('–'),
                TextColumn::make('insurer_claim_number')->label('Nr. dosar asigurător')->searchable()->placeholder('–')->toggleable(),
                TextColumn::make('status')->label('Stare')->badge(),
                TextColumn::make('assignee.name')->label('Responsabil')->placeholder('–'),
                TextColumn::make('deadline_at')->label('Termen')->dateTime('d.m.Y H:i')->placeholder('–')->sortable()
                    ->color(fn (Claim $record): ?string => static::isOverdue($record) ? 'danger' : null)
                    ->icon(fn (Claim $record): ?string => static::isOverdue($record) ? 'heroicon-o-exclamation-triangle' : null),
                TextColumn::make('estimated_value')->label('Estimat')->formatStateUsing(fn ($state): string => Money::format($state))->placeholder('–')->alignEnd()->toggleable(),
                TextColumn::make('created_at')->label('Deschis')->dateTime('d.m.Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Stare')->options(ClaimStatus::options())->multiple(),
                SelectFilter::make('insurance_type')->label('Tip asigurare')->options(InsuranceType::options()),
                SelectFilter::make('insurer_id')->label('Asigurător')->options(fn (): array => Insurer::query()->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('assigned_to')->label('Responsabil')->options(fn (): array => CrmForm::users()),
                Filter::make('open')->label('Deschise')->toggle()->query(fn (Builder $query): Builder => $query->open()),
                Filter::make('overdue')->label('Termen depășit')->toggle()
                    ->query(fn (Builder $query): Builder => $query->open()->whereNotNull('deadline_at')->where('deadline_at', '<', now())),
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
            RelationManagers\QuotesRelationManager::class,
            RelationManagers\WorkOrdersRelationManager::class,
            CommunicationsRelationManager::class,
            NotesRelationManager::class,
            TasksRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListClaims::route('/'),
            'create' => Pages\CreateClaim::route('/create'),
            'view' => Pages\ViewClaim::route('/{record}'),
            'edit' => Pages\EditClaim::route('/{record}/edit'),
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['number', 'insurer_claim_number', 'policy_number'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record->number;
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return array_filter(['Client' => $record->customer?->display_name, 'Auto' => $record->vehicle?->plate, 'Stare' => $record->status?->label()]);
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->whereNull('deleted_at')->with(['customer', 'vehicle']);
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return static::getUrl('view', ['record' => $record]);
    }
}
