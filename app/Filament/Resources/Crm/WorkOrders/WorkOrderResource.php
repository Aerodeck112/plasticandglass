<?php

namespace App\Filament\Resources\Crm\WorkOrders;

use App\Enums\LineItemType;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\Crm\Concerns\CrmForm;
use App\Filament\Resources\Crm\Concerns\HasModuleAuthorization;
use App\Filament\Resources\Crm\Quotes\QuoteResource;
use App\Filament\Resources\Crm\Shared\AttachmentsPanel;
use App\Filament\Resources\Crm\Shared\CommunicationsRelationManager;
use App\Filament\Resources\Crm\Shared\NotesRelationManager;
use App\Filament\Resources\Crm\Shared\TasksRelationManager;
use App\Models\Department;
use App\Models\WorkOrder;
use App\Services\Crm\Timeline;
use App\Support\Money;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class WorkOrderResource extends Resource
{
    use \App\Support\Filament\SentenceCaseLabels;

    use HasModuleAuthorization;

    protected static ?string $model = WorkOrder::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-wrench-screwdriver';

    protected static string|\UnitEnum|null $navigationGroup = 'CRM';

    protected static ?int $navigationSort = 60;

    protected static ?string $modelLabel = 'lucrare';

    protected static ?string $pluralModelLabel = 'lucrări';

    protected static ?string $navigationLabel = 'Lucrări';

    protected static ?string $recordTitleAttribute = 'number';

    public static function permissionModule(): string
    {
        return 'work_orders';
    }

    public static function form(Schema $schema): Schema
    {
        // One section per row: the 12-column line-item repeater is unusable at half width.
        return $schema->columns(1)->components([
            Section::make('Lucrare')->columns(3)->schema([
                Hidden::make('quote_id'), Hidden::make('lead_id'), Hidden::make('claim_id'),
                TextInput::make('title')->label('Titlu')->required()->maxLength(255)->columnSpanFull(),
                CrmForm::customerSelect(),
                CrmForm::vehicleSelect(),
                TextInput::make('mileage_in')->label('Kilometraj la intrare')->numeric()->integer()->minValue(0)->maxValue(9999999),
                CrmForm::userSelect(),
                Select::make('department_id')->label('Departament')->options(fn (): array => Department::query()->orderBy('sort_order')->pluck('name', 'id')->all()),
                DateTimePicker::make('estimated_completion_at')->label('Termen estimat de finalizare')->seconds(false)->displayFormat('d.m.Y H:i'),
            ]),
            Section::make('Servicii și materiale')->description('Costurile (manoperă / materiale / total) se calculează automat din aceste poziții la salvare.')->schema([
                Repeater::make('items')->hiddenLabel()->relationship()->orderColumn('sort_order')->addActionLabel('Adaugă poziție')->columns(12)->defaultItems(0)
                    ->itemLabel(fn (array $state): ?string => filled($state['description'] ?? null) ? str((string) $state['description'])->limit(60)->toString() : null)
                    ->schema([
                        Select::make('type')->label('Tip')->options(LineItemType::options())->default(LineItemType::Labor->value)->required()->columnSpan(2),
                        TextInput::make('description')->label('Descriere')->required()->maxLength(1000)->columnSpan(6),
                        TextInput::make('quantity')->label('Cant.')->numeric()->required()->default(1)->minValue(0.01)->maxValue(99999999)->columnSpan(2),
                        TextInput::make('unit')->label('U.M.')->maxLength(16)->columnSpan(2),
                        TextInput::make('unit_price')->label('Preț unitar (fără TVA)')->numeric()->required()->default(0)->minValue(0)->maxValue(99999999)->columnSpan(3),
                        TextInput::make('unit_cost')->label('Cost intern unitar')->numeric()->default(0)->minValue(0)->maxValue(99999999)->columnSpan(3)
                            ->dehydrateStateUsing(fn ($state) => is_numeric($state) ? $state : 0),
                        Checkbox::make('is_done')->label('Efectuat')->columnSpan(2)->inline(false),
                    ]),
            ]),
            Section::make('Note')->columns(2)->schema([
                Textarea::make('customer_visible_notes')->label('Note vizibile clientului')->rows(4)
                    ->helperText('Apar pe fișa de intervenție tipărită și în portalul clientului.'),
                Textarea::make('internal_notes')->label('Note interne')->rows(4)->helperText('Nu sunt afișate niciodată clientului.'),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Lucrare')->columns(4)->schema([
                TextEntry::make('number')->label('Număr')->weight('bold')->copyable(),
                TextEntry::make('status')->label('Stare')->badge(),
                TextEntry::make('title')->label('Titlu')->columnSpan(2),
                TextEntry::make('customer.display_name')->label('Client')->placeholder('–'),
                TextEntry::make('vehicle.label')->label('Autovehicul')->placeholder('–'),
                TextEntry::make('mileage_in')->label('Km la intrare')->placeholder('–'),
                TextEntry::make('assignee.name')->label('Responsabil')->placeholder('–'),
                TextEntry::make('department.name')->label('Departament')->placeholder('–'),
                TextEntry::make('quote.number')->label('Ofertă')->placeholder('–')
                    ->url(fn (WorkOrder $record): ?string => $record->quote && auth()->user()?->can('quotes.view')
                        ? QuoteResource::getUrl('view', ['record' => $record->quote]) : null),
                TextEntry::make('claim.number')->label('Dosar daună')->placeholder('–'),
                TextEntry::make('estimated_completion_at')->label('Termen estimat')->dateTime('d.m.Y H:i')->placeholder('–')
                    ->color(fn (WorkOrder $record): ?string => $record->estimated_completion_at?->isPast() && $record->completed_at === null ? 'danger' : null),
                TextEntry::make('started_at')->label('Începută la')->dateTime('d.m.Y H:i')->placeholder('–'),
                TextEntry::make('completed_at')->label('Finalizată la')->dateTime('d.m.Y H:i')->placeholder('–'),
                TextEntry::make('delivered_at')->label('Predată la')->dateTime('d.m.Y H:i')->placeholder('–'),
            ]),
            Section::make('Costuri (fără TVA)')->columns(3)->schema([
                TextEntry::make('labor_cost')->label('Manoperă și servicii')->formatStateUsing(fn ($state): string => Money::format($state)),
                TextEntry::make('materials_cost')->label('Materiale')->formatStateUsing(fn ($state): string => Money::format($state)),
                TextEntry::make('total_cost')->label('Total')->weight('bold')->formatStateUsing(fn ($state): string => Money::format($state)),
            ]),
            Section::make('Note')->columns(2)->schema([
                TextEntry::make('customer_visible_notes')->label('Note vizibile clientului')->placeholder('–'),
                TextEntry::make('internal_notes')->label('Note interne')->placeholder('–'),
            ]),
            Livewire::make(AttachmentsPanel::class, ['heading' => 'Fotografii înainte / după și documente'])->key('work-order-attachments')->columnSpanFull(),
            Section::make('Istoric stări și modificări')->collapsible()->schema([
                View::make('filament.crm.timeline')->viewData(fn (WorkOrder $record): array => ['entries' => Timeline::for($record)]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'vehicle', 'assignee', 'department']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label('Număr')->searchable()->weight('bold')->sortable(),
                TextColumn::make('title')->label('Lucrare')->searchable()->limit(40),
                TextColumn::make('customer.display_name')->label('Client')->placeholder('–'),
                TextColumn::make('vehicle.plate')->label('Auto')->placeholder('–'),
                TextColumn::make('status')->label('Stare')->badge(),
                TextColumn::make('assignee.name')->label('Responsabil')->placeholder('–'),
                TextColumn::make('department.name')->label('Departament')->placeholder('–')->toggleable(),
                TextColumn::make('estimated_completion_at')->label('Termen')->dateTime('d.m.Y H:i')->placeholder('–')->sortable()
                    ->color(fn (WorkOrder $record): ?string => $record->estimated_completion_at?->isPast() && $record->completed_at === null ? 'danger' : null),
                TextColumn::make('total_cost')->label('Total')->formatStateUsing(fn ($state): string => Money::format($state))->alignEnd()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Stare')->options(WorkOrderStatus::options())->multiple(),
                SelectFilter::make('assigned_to')->label('Responsabil')->options(fn (): array => CrmForm::users()),
                SelectFilter::make('department_id')->label('Departament')->options(fn (): array => Department::query()->pluck('name', 'id')->all()),
                Filter::make('open')->label('În desfășurare')->toggle()->query(fn (Builder $query): Builder => $query->open()),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\ItemsRelationManager::class,
            CommunicationsRelationManager::class,
            NotesRelationManager::class,
            TasksRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWorkOrders::route('/'),
            'create' => Pages\CreateWorkOrder::route('/create'),
            'view' => Pages\ViewWorkOrder::route('/{record}'),
            'edit' => Pages\EditWorkOrder::route('/{record}/edit'),
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['number', 'title'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record->number.' – '.$record->title;
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return array_filter(['Client' => $record->customer?->display_name, 'Auto' => $record->vehicle?->plate]);
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with(['customer', 'vehicle']);
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return static::getUrl('view', ['record' => $record]);
    }
}
