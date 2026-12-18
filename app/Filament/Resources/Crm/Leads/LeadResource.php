<?php

namespace App\Filament\Resources\Crm\Leads;

use App\Enums\LeadType;
use App\Enums\Priority;
use App\Filament\Resources\Crm\Concerns\CrmForm;
use App\Filament\Resources\Crm\Concerns\HasModuleAuthorization;
use App\Filament\Resources\Crm\Customers\CustomerResource;
use App\Filament\Resources\Crm\Shared\AttachmentsPanel;
use App\Filament\Resources\Crm\Shared\CommunicationsRelationManager;
use App\Filament\Resources\Crm\Shared\NotesRelationManager;
use App\Filament\Resources\Crm\Shared\TasksRelationManager;
use App\Models\Lead;
use App\Models\PipelineStage;
use App\Models\Service;
use App\Services\Crm\Timeline;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadResource extends Resource
{
    use \App\Support\Filament\SentenceCaseLabels;

    use HasModuleAuthorization;

    protected static ?string $model = Lead::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-inbox-stack';

    protected static string|\UnitEnum|null $navigationGroup = 'CRM';

    protected static ?int $navigationSort = 10;

    protected static ?string $modelLabel = 'lead';

    protected static ?string $pluralModelLabel = 'lead-uri';

    protected static ?string $navigationLabel = 'Lead-uri';

    protected static ?string $recordTitleAttribute = 'reference';

    public static function permissionModule(): string
    {
        return 'leads';
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Lead::query()->open()->whereNull('contacted_at')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Solicitări necontactate';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Solicitare')->columns(2)->schema([
                TextInput::make('title')->label('Titlu')->required()->maxLength(255)->columnSpanFull(),
                Select::make('type')->label('Tip')->options(LeadType::options())->required()->default(LeadType::Quote->value),
                Select::make('service_id')->label('Serviciu')->searchable()->preload()
                    ->options(fn (): array => Service::query()->orderBy('title')->pluck('title', 'id')->all()),
                Select::make('pipeline_stage_id')->label('Etapă')
                    ->options(fn (): array => PipelineStage::query()->ordered()->pluck('name', 'id')->all())
                    ->default(fn () => PipelineStage::defaultStage()?->getKey())
                    ->visibleOn('create')
                    ->helperText('După creare, etapa se schimbă din acțiunea „Mută în etapa” sau din Kanban.'),
                Select::make('priority')->label('Prioritate')->options(Priority::options())->required()->default(Priority::Normal->value),
                CrmForm::userSelect()->disabled(fn (): bool => ! static::canAssign())->dehydrated(fn (): bool => static::canAssign()),
                TextInput::make('estimated_value')->label('Valoare estimată (RON)')->numeric()->minValue(0)->maxValue(99999999),
                DateTimePicker::make('due_at')->label('Termen')->seconds(false)->displayFormat('d.m.Y H:i'),
                Toggle::make('via_insurance')->label('Prin asigurare'),
                Textarea::make('description')->label('Descriere')->rows(4)->columnSpanFull(),
            ]),
            Section::make('Client și autovehicul')->columns(2)->schema([
                CrmForm::customerSelect()->helperText('Opțional – un lead poate exista înainte de a avea fișă de client.'),
                CrmForm::vehicleSelect(),
                TextInput::make('contact_name')->label('Nume contact')->maxLength(255),
                TextInput::make('contact_phone')->label('Telefon contact')->tel()->maxLength(32),
                TextInput::make('contact_email')->label('E-mail contact')->email()->maxLength(255),
            ]),
            Section::make('Sursă')->columns(3)->collapsed()->schema([
                TextInput::make('source')->label('Sursă')->maxLength(64)->datalist(['website', 'telefon', 'email', 'recomandare', 'walk-in', 'facebook', 'google']),
                TextInput::make('source_detail')->label('Detaliu sursă')->maxLength(255),
                TextInput::make('utm_source')->label('UTM source')->maxLength(255),
                TextInput::make('utm_medium')->label('UTM medium')->maxLength(255),
                TextInput::make('utm_campaign')->label('UTM campaign')->maxLength(255),
                TextInput::make('utm_term')->label('UTM term')->maxLength(255),
                TextInput::make('utm_content')->label('UTM content')->maxLength(255),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Solicitare')->columns(4)->schema([
                TextEntry::make('reference')->label('Referință')->copyable()->weight('bold'),
                TextEntry::make('stage.name')->label('Etapă')->badge()->color(fn (Lead $record): string => $record->stage?->color ?: 'gray'),
                TextEntry::make('type')->label('Tip')->badge(),
                TextEntry::make('priority')->label('Prioritate')->badge(),
                TextEntry::make('title')->label('Titlu')->columnSpan(2),
                TextEntry::make('service.title')->label('Serviciu')->placeholder('–'),
                TextEntry::make('assignee.name')->label('Responsabil')->placeholder('Neatribuit'),
                TextEntry::make('estimated_value')->label('Valoare estimată')->formatStateUsing(fn ($state): string => Money::format($state))->placeholder('–'),
                TextEntry::make('due_at')->label('Termen')->dateTime('d.m.Y H:i')->placeholder('–')
                    ->color(fn (Lead $record): ?string => $record->due_at?->isPast() && ! $record->isClosed() ? 'danger' : null),
                TextEntry::make('contacted_at')->label('Contactat la')->dateTime('d.m.Y H:i')->placeholder('Necontactat'),
                TextEntry::make('via_insurance')->label('Prin asigurare')->formatStateUsing(fn ($state): string => $state ? 'Da' : 'Nu'),
                TextEntry::make('description')->label('Descriere')->columnSpanFull()->placeholder('–')->prose(),
                TextEntry::make('lost_reason')->label('Motiv pierdere')->columnSpanFull()->color('danger')
                    ->visible(fn (Lead $record): bool => filled($record->lost_reason)),
            ]),
            Section::make('Client și autovehicul')->columns(4)->schema([
                TextEntry::make('customer.display_name')->label('Client')->placeholder('Fără fișă de client')
                    ->url(fn (Lead $record): ?string => $record->customer && auth()->user()?->can('customers.view')
                        ? CustomerResource::getUrl('view', ['record' => $record->customer]) : null),
                TextEntry::make('contact_name')->label('Nume contact')->placeholder('–'),
                TextEntry::make('contact_phone')->label('Telefon')->placeholder('–')
                    ->url(fn ($state): ?string => filled($state) ? 'tel:'.preg_replace('/[^0-9+]/', '', (string) $state) : null),
                TextEntry::make('contact_email')->label('E-mail')->placeholder('–')->copyable(),
                TextEntry::make('vehicle.label')->label('Autovehicul')->placeholder('–'),
                TextEntry::make('vehicle.plate')->label('Nr. înmatriculare')->placeholder('–'),
                TextEntry::make('vehicle.vin')->label('Serie șasiu (VIN)')->placeholder('–'),
            ]),
            Section::make('Sursă și UTM')->columns(4)->collapsible()->schema([
                TextEntry::make('source')->label('Sursă')->placeholder('–'),
                TextEntry::make('source_detail')->label('Detaliu')->placeholder('–'),
                TextEntry::make('utm_source')->label('UTM source')->placeholder('–'),
                TextEntry::make('utm_medium')->label('UTM medium')->placeholder('–'),
                TextEntry::make('utm_campaign')->label('UTM campaign')->placeholder('–'),
                TextEntry::make('utm_term')->label('UTM term')->placeholder('–'),
                TextEntry::make('utm_content')->label('UTM content')->placeholder('–'),
                TextEntry::make('referrer')->label('Referrer')->placeholder('–'),
                TextEntry::make('landing_page')->label('Pagina de intrare')->placeholder('–')->columnSpan(2),
                TextEntry::make('created_at')->label('Creat la')->dateTime('d.m.Y H:i'),
            ]),
            Livewire::make(AttachmentsPanel::class, ['heading' => 'Fotografii și documente'])->key('lead-attachments')->columnSpanFull(),
            Section::make('Istoric modificări')->collapsible()->schema([
                View::make('filament.crm.timeline')->viewData(fn (Lead $record): array => ['entries' => Timeline::for($record)]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['stage', 'customer', 'assignee', 'service']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('reference')->label('Referință')->searchable()->sortable()->weight('bold'),
                TextColumn::make('title')->label('Titlu')->searchable()->limit(40)->tooltip(fn (Lead $record): string => $record->title),
                TextColumn::make('contact')->label('Contact')
                    ->state(fn (Lead $record): ?string => $record->contact_display_name)
                    ->description(fn (Lead $record): ?string => $record->contact_phone ?: $record->contact_email)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $q) => $q
                        ->where('contact_name', 'like', "%{$search}%")
                        ->orWhere('contact_email', 'like', "%{$search}%")
                        ->orWhere('contact_phone', 'like', "%{$search}%"))),
                TextColumn::make('stage.name')->label('Etapă')->badge()->color(fn (Lead $record): string => $record->stage?->color ?: 'gray'),
                TextColumn::make('type')->label('Tip')->badge()->toggleable(),
                TextColumn::make('priority')->label('Prioritate')->badge()->sortable(),
                TextColumn::make('service.title')->label('Serviciu')->placeholder('–')->toggleable(),
                TextColumn::make('assignee.name')->label('Responsabil')->placeholder('Neatribuit'),
                TextColumn::make('estimated_value')->label('Valoare')->formatStateUsing(fn ($state): string => Money::format($state))->placeholder('–')->sortable()->alignEnd(),
                TextColumn::make('source')->label('Sursă')->placeholder('–')->toggleable(),
                IconColumn::make('via_insurance')->label('Asigurare')->boolean()->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('contacted')->label('Contactat')->boolean()->state(fn (Lead $record): bool => $record->contacted_at !== null),
                TextColumn::make('created_at')->label('Creat')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('pipeline_stage_id')->label('Etapă')->multiple()
                    ->options(fn (): array => PipelineStage::query()->ordered()->pluck('name', 'id')->all()),
                SelectFilter::make('type')->label('Tip')->options(LeadType::options()),
                SelectFilter::make('source')->label('Sursă')
                    ->options(fn (): array => Lead::query()->whereNotNull('source')->distinct()->orderBy('source')->limit(100)->pluck('source', 'source')->all()),
                SelectFilter::make('assigned_to')->label('Responsabil')->options(fn (): array => CrmForm::users())->searchable(),
                SelectFilter::make('priority')->label('Prioritate')->options(Priority::options()),
                TernaryFilter::make('via_insurance')->label('Prin asigurare'),
                Filter::make('uncontacted')->label('Necontactate (în așteptare)')->toggle()
                    ->query(fn (Builder $query): Builder => $query->whereNull('contacted_at')->whereNull('closed_at')),
                Filter::make('unassigned')->label('Neatribuite')->toggle()->query(fn (Builder $query): Builder => $query->whereNull('assigned_to')),
                Filter::make('created')->label('Perioadă')
                    ->schema([
                        DatePicker::make('from')->label('De la'),
                        DatePicker::make('until')->label('Până la'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date))),
            ])
            ->headerActions([
                Action::make('exportCsv')->label('Export CSV')->icon('heroicon-o-arrow-down-tray')->color('gray')
                    ->authorize(fn (): bool => static::userCan('view'))
                    ->action(function ($livewire) {
                        audit('leads.exported', null, ['scope' => 'filtered']);

                        return static::exportCsv($livewire->getTableQueryForExport()->with(['stage', 'customer', 'assignee', 'service'])->lazy(200));
                    }),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('assign')->label('Atribuie responsabil')->icon('heroicon-o-user-plus')
                        ->authorize(fn (): bool => static::canAssign())
                        ->schema([CrmForm::userSelect()->required()])
                        ->action(function (Collection $records, array $data): void {
                            $records->each(fn (Lead $lead) => $lead->update(['assigned_to' => $data['assigned_to']]));
                            audit('leads.bulk_assigned', null, ['lead_ids' => $records->modelKeys(), 'assigned_to' => $data['assigned_to']]);
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('exportSelected')->label('Export CSV (selecție)')->icon('heroicon-o-arrow-down-tray')
                        ->authorize(fn (): bool => static::userCan('view'))
                        ->action(function (Collection $records) {
                            audit('leads.exported', null, ['scope' => 'selection', 'count' => $records->count()]);

                            return static::exportCsv($records->loadMissing(['stage', 'customer', 'assignee', 'service']));
                        }),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /** @param iterable<Lead> $leads */
    public static function exportCsv(iterable $leads): StreamedResponse
    {
        $rows = (function () use ($leads) {
            foreach ($leads as $lead) {
                yield [
                    $lead->reference, $lead->title, $lead->type?->label(), $lead->stage?->name, $lead->priority?->label(),
                    $lead->contact_display_name, $lead->contact_phone, $lead->contact_email, $lead->service?->title,
                    $lead->assignee?->name, $lead->estimated_value, $lead->source, $lead->utm_source, $lead->utm_medium, $lead->utm_campaign,
                    $lead->via_insurance ? 'Da' : 'Nu', $lead->contacted_at?->format('d.m.Y H:i'), $lead->created_at?->format('d.m.Y H:i'),
                ];
            }
        })();

        return CrmForm::csv('lead-uri-'.now()->format('Y-m-d-His').'.csv', [
            'Referință', 'Titlu', 'Tip', 'Etapă', 'Prioritate', 'Contact', 'Telefon', 'E-mail', 'Serviciu', 'Responsabil', 'Valoare estimată',
            'Sursă', 'UTM source', 'UTM medium', 'UTM campaign', 'Prin asigurare', 'Contactat la', 'Creat la',
        ], $rows);
    }

    public static function canAssign(): bool
    {
        return (bool) auth()->user()?->can('leads.assign');
    }

    public static function getRelations(): array
    {
        return [
            CommunicationsRelationManager::class,
            NotesRelationManager::class,
            TasksRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLeads::route('/'),
            'create' => Pages\CreateLead::route('/create'),
            'view' => Pages\ViewLead::route('/{record}'),
            'edit' => Pages\EditLead::route('/{record}/edit'),
        ];
    }

    // --- Global search ---

    public static function getGloballySearchableAttributes(): array
    {
        return ['reference', 'title', 'contact_name', 'contact_email', 'contact_phone'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record->reference.' – '.$record->title;
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return array_filter(['Contact' => $record->contact_display_name, 'Etapă' => $record->stage?->name]);
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with(['stage', 'customer']);
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return static::getUrl('view', ['record' => $record]);
    }
}
