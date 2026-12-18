<?php

namespace App\Filament\Resources\Crm\Quotes;

use App\Enums\LineItemType;
use App\Enums\QuoteStatus;
use App\Filament\Resources\Crm\Concerns\CrmForm;
use App\Filament\Resources\Crm\Concerns\HasModuleAuthorization;
use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Filament\Resources\Crm\Shared\AttachmentsPanel;
use App\Filament\Resources\Crm\Shared\CommunicationsRelationManager;
use App\Filament\Resources\Crm\Shared\NotesRelationManager;
use App\Models\Quote;
use App\Models\Service;
use App\Services\Crm\QuoteService;
use App\Support\Money;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class QuoteResource extends Resource
{
    use \App\Support\Filament\SentenceCaseLabels;

    use HasModuleAuthorization;

    protected static ?string $model = Quote::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static string|\UnitEnum|null $navigationGroup = 'CRM';

    protected static ?int $navigationSort = 40;

    protected static ?string $modelLabel = 'ofertă';

    protected static ?string $pluralModelLabel = 'oferte';

    protected static ?string $navigationLabel = 'Oferte';

    protected static ?string $recordTitleAttribute = 'number';

    public static function permissionModule(): string
    {
        return 'quotes';
    }

    /** Closed quotes (accepted / rejected / cancelled) are immutable. */
    public static function isEditable(Quote $quote): bool
    {
        return ! in_array($quote->status, [QuoteStatus::Accepted, QuoteStatus::Rejected, QuoteStatus::Cancelled], true);
    }

    public static function canEdit(Model $record): bool
    {
        return parent::canEdit($record) && static::isEditable($record);
    }

    public static function defaultVatRate(): ?string
    {
        $rate = settings('company.vat_rate');

        return is_numeric($rate) ? (string) $rate : null;
    }

    public static function form(Schema $schema): Schema
    {
        // One section per row: the 12-column line-item repeater is unusable at half width.
        return $schema->columns(1)->components([
            Section::make('Detalii ofertă')->columns(2)->schema([
                Hidden::make('lead_id'),
                Hidden::make('claim_id'),
                TextInput::make('title')->label('Titlu')->maxLength(255)->columnSpanFull(),
                CrmForm::customerSelect(),
                CrmForm::vehicleSelect(),
                DatePicker::make('valid_until')->label('Valabilă până la')->displayFormat('d.m.Y')
                    ->default(fn () => now()->addDays(max(1, (int) settings('crm.quote_validity_days', 30)))->toDateString())
                    ->helperText('După această dată oferta trimisă expiră automat.'),
                Textarea::make('intro')->label('Text introductiv')->rows(3)->columnSpanFull(),
            ]),

            Section::make('Poziții')->schema([
                Repeater::make('items')->hiddenLabel()->relationship()->orderColumn('sort_order')
                    ->addActionLabel('Adaugă poziție')->columns(12)->minItems(0)->defaultItems(1)
                    ->itemLabel(fn (array $state): ?string => filled($state['description'] ?? null) ? str((string) $state['description'])->limit(60)->toString() : null)
                    ->schema([
                        Select::make('type')->label('Tip')->options(LineItemType::options())->default(LineItemType::Service->value)->required()->columnSpan(2),
                        Select::make('service_id')->label('Serviciu (opțional)')->searchable()->preload()->columnSpan(3)
                            ->options(fn (): array => Service::query()->orderBy('title')->pluck('title', 'id')->all())
                            ->live()
                            ->afterStateUpdated(function ($state, Get $get, Set $set): void {
                                if (filled($state) && blank($get('description'))) {
                                    $set('description', (string) Service::query()->whereKey($state)->value('title'));
                                }
                            }),
                        TextInput::make('description')->label('Descriere')->required()->maxLength(1000)->columnSpan(7),
                        TextInput::make('quantity')->label('Cantitate')->numeric()->required()->default(1)->minValue(0.01)->maxValue(99999999)->live(onBlur: true)->columnSpan(2),
                        TextInput::make('unit')->label('U.M.')->maxLength(16)->placeholder('buc / ore')->columnSpan(2),
                        TextInput::make('unit_price')->label('Preț unitar (fără TVA)')->numeric()->required()->default(0)->minValue(0)->maxValue(99999999)->live(onBlur: true)->columnSpan(3),
                        TextInput::make('discount_percent')->label('Discount %')->numeric()->default(0)->minValue(0)->maxValue(100)->live(onBlur: true)->columnSpan(2)
                            ->dehydrateStateUsing(fn ($state) => is_numeric($state) ? $state : 0),
                        TextInput::make('vat_rate')->label('TVA % (poziție)')->numeric()->minValue(0)->maxValue(100)->live(onBlur: true)->columnSpan(3)
                            ->placeholder('cota ofertei')->helperText('Gol = cota de TVA a ofertei.')
                            ->dehydrateStateUsing(fn ($state) => is_numeric($state) ? $state : null),
                    ]),
            ]),

            Section::make('Totaluri')->columns(2)->schema([
                Placeholder::make('vat_warning')->hiddenLabel()->columnSpanFull()
                    ->visible(fn (): bool => static::defaultVatRate() === null)
                    ->content(new HtmlString('<strong style="color:#b45309;">Atenție: cota de TVA implicită a companiei nu este configurată (Setări → Companie). '
                        .'Alegeți explicit cota de TVA pentru această ofertă – aplicația nu presupune nicio cotă.</strong>')),
                TextInput::make('vat_rate')->label('Cota de TVA a ofertei (%)')->numeric()->required()->minValue(0)->maxValue(100)->live(onBlur: true)
                    ->default(fn (): ?string => static::defaultVatRate())
                    ->validationMessages(['required' => 'Alegeți cota de TVA a ofertei. Aplicația nu presupune nicio cotă.']),
                TextInput::make('discount_total')->label('Discount global (RON, fără TVA)')->numeric()->default(0)->minValue(0)->maxValue(99999999)->live(onBlur: true)
                    ->dehydrateStateUsing(fn ($state) => is_numeric($state) ? $state : 0),
                Placeholder::make('totals_preview')->label('Total calculat')->columnSpanFull()
                    ->content(fn (Get $get): HtmlString => static::totalsHtml((array) ($get('items') ?? []), $get('discount_total'), $get('vat_rate'))),
                Textarea::make('terms')->label('Termeni și condiții')->rows(4)->columnSpanFull(),
            ]),
        ]);
    }

    /** @param array<int|string, array<string, mixed>> $items */
    public static function totalsHtml(array $items, mixed $discount, mixed $vatRate): HtmlString
    {
        $totals = QuoteService::previewTotals($items, $discount, $vatRate);
        $row = fn (string $label, string $value, bool $strong = false): string => '<tr><td style="padding:2px 16px 2px 0;">'.e($label).'</td>'
            .'<td style="padding:2px 0;text-align:right;font-variant-numeric:tabular-nums;'.($strong ? 'font-weight:700;font-size:1.1em;' : '').'">'.e($value).'</td></tr>';

        $html = '<table>'.$row('Subtotal (fără TVA)', Money::format($totals['subtotal']));
        if ((float) $totals['line_discount_total'] > 0) {
            $html .= $row('din care discount pe poziții', '−'.Money::format($totals['line_discount_total']));
        }
        if ((float) $totals['discount_total'] > 0) {
            $html .= $row('Discount global', '−'.Money::format($totals['discount_total']));
        }

        if ($totals['vat_rate_missing']) {
            $html .= '<tr><td colspan="2" style="color:#b91c1c;font-weight:600;padding:4px 0;">TVA: alegeți cota de TVA pentru a calcula totalul.</td></tr>';
        } else {
            foreach ($totals['vat_breakdown'] as $vat) {
                $html .= $row('TVA '.rtrim(rtrim($vat['rate'], '0'), '.').'%', Money::format($vat['vat']));
            }
            $html .= $row('Total de plată', Money::format($totals['total']), true);
        }

        $limit = QuoteService::maxDiscountPercent();
        $highest = QuoteService::highestDiscountPercent($items, $discount);
        if ($limit !== null && $highest > $limit) {
            $html .= '<tr><td colspan="2" style="color:#b45309;font-weight:600;padding:4px 0;">Discountul maxim aplicat ('.e(number_format($highest, 2, ',', '.'))
                .'%) depășește pragul de '.e(number_format($limit, 2, ',', '.')).'% – este necesar dreptul de aprobare a discounturilor.</td></tr>';
        }

        return new HtmlString($html.'</table>');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Ofertă')->columns(4)->schema([
                TextEntry::make('number')->label('Număr')->weight('bold')->copyable(),
                TextEntry::make('status')->label('Stare')->badge(),
                TextEntry::make('version')->label('Versiune'),
                TextEntry::make('valid_until')->label('Valabilă până la')->date('d.m.Y')->placeholder('–')
                    ->color(fn (Quote $record): ?string => $record->isExpired() ? 'danger' : null),
                TextEntry::make('title')->label('Titlu')->placeholder('–')->columnSpan(2),
                TextEntry::make('customer.display_name')->label('Client')->placeholder('–'),
                TextEntry::make('vehicle.label')->label('Autovehicul')->placeholder('–'),
                TextEntry::make('lead.reference')->label('Lead')->placeholder('–')
                    ->url(fn (Quote $record): ?string => $record->lead && auth()->user()?->can('leads.view')
                        ? LeadResource::getUrl('view', ['record' => $record->lead]) : null),
                TextEntry::make('creator.name')->label('Creată de')->placeholder('–'),
                TextEntry::make('sent_at')->label('Trimisă la')->dateTime('d.m.Y H:i')->placeholder('Netrimisă'),
                TextEntry::make('viewed_at')->label('Vizualizată la')->dateTime('d.m.Y H:i')->placeholder('–'),
                TextEntry::make('intro')->label('Text introductiv')->placeholder('–')->columnSpanFull(),
            ]),
            Section::make('Răspunsul clientului')->columns(4)
                ->visible(fn (Quote $record): bool => $record->accepted_at !== null || $record->rejected_at !== null)
                ->schema([
                    TextEntry::make('accepted_at')->label('Acceptată la')->dateTime('d.m.Y H:i')->placeholder('–'),
                    TextEntry::make('accepted_name')->label('Acceptată de')->placeholder('–'),
                    TextEntry::make('accepted_ip')->label('Adresă IP')->placeholder('–'),
                    TextEntry::make('rejected_at')->label('Refuzată la')->dateTime('d.m.Y H:i')->placeholder('–'),
                    TextEntry::make('reject_reason')->label('Motivul refuzului')->placeholder('–')->columnSpanFull(),
                ]),
            Section::make('Poziții și totaluri')->schema([
                View::make('filament.crm.quote-items')->viewData(function (Quote $record): array {
                    $items = $record->items()->get();

                    return ['items' => $items, 'totals' => Money::totals($items, $record->discount_total, $record->vat_rate), 'quote' => $record];
                }),
            ]),
            Section::make('Termeni și condiții')->collapsed()->visible(fn (Quote $record): bool => filled($record->terms))->schema([
                TextEntry::make('terms')->hiddenLabel(),
            ]),
            Livewire::make(AttachmentsPanel::class, ['heading' => 'PDF-uri generate', 'only' => ['quote_pdf'], 'readOnly' => true])
                ->key('quote-attachments')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'vehicle']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label('Număr')->searchable()->weight('bold')->sortable(),
                TextColumn::make('title')->label('Titlu')->searchable()->limit(40)->placeholder('–'),
                TextColumn::make('customer.display_name')->label('Client')->placeholder('–'),
                TextColumn::make('vehicle.plate')->label('Auto')->placeholder('–')->toggleable(),
                TextColumn::make('status')->label('Stare')->badge(),
                TextColumn::make('version')->label('Vers.')->alignEnd()->toggleable(),
                TextColumn::make('total')->label('Total (cu TVA)')->formatStateUsing(fn ($state): string => Money::format($state))->alignEnd()->sortable(),
                TextColumn::make('valid_until')->label('Valabilă până la')->date('d.m.Y')->placeholder('–')->sortable()
                    ->color(fn (Quote $record): ?string => $record->isExpired() ? 'danger' : null),
                TextColumn::make('sent_at')->label('Trimisă')->dateTime('d.m.Y H:i')->placeholder('–')->toggleable(),
                TextColumn::make('created_at')->label('Creată')->dateTime('d.m.Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Stare')->options(QuoteStatus::options())->multiple(),
                Filter::make('awaiting')->label('Așteaptă răspuns')->toggle()
                    ->query(fn (Builder $query): Builder => $query->whereIn('status', [QuoteStatus::Sent->value, QuoteStatus::Viewed->value])),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\VersionsRelationManager::class,
            CommunicationsRelationManager::class,
            NotesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListQuotes::route('/'),
            'create' => Pages\CreateQuote::route('/create'),
            'view' => Pages\ViewQuote::route('/{record}'),
            'edit' => Pages\EditQuote::route('/{record}/edit'),
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['number', 'title'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record->number.($record->title ? ' – '.$record->title : '');
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return array_filter(['Client' => $record->customer?->display_name, 'Stare' => $record->status?->label()]);
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with('customer');
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return static::getUrl('view', ['record' => $record]);
    }
}
