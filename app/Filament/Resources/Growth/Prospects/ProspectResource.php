<?php

namespace App\Filament\Resources\Growth\Prospects;

use App\Enums\ContactEligibility;
use App\Enums\ProspectStatus;
use App\Filament\Resources\Growth\Concerns\GrowthAuthorization;
use App\Models\Prospect;
use App\Services\Prospecting\Extraction\EmailClassifier;
use App\Services\Prospecting\IndustryCatalog;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Creștere → Prospecte: B2B companies found by the prospecting engine or added by hand. Company-level data only;
 * every fact shows its source. Nothing on these screens sends a message.
 */
class ProspectResource extends Resource
{
    use \App\Support\Filament\SentenceCaseLabels;

    use GrowthAuthorization;

    protected static ?string $model = Prospect::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-storefront';

    protected static string|\UnitEnum|null $navigationGroup = 'Creștere';

    protected static ?int $navigationSort = 10;

    protected static ?string $modelLabel = 'prospect';

    protected static ?string $pluralModelLabel = 'prospecte';

    protected static ?string $navigationLabel = 'Prospecte';

    protected static ?string $recordTitleAttribute = 'company_name';

    public static function permissionModule(): string
    {
        return 'prospects';
    }

    public static function scoreColor(?int $score): string
    {
        return match (true) {
            $score >= 70 => 'success',
            $score >= 40 => 'warning',
            default => 'gray',
        };
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Companie')->columns(2)->schema([
                TextInput::make('company_name')->label('Denumire')->required()->maxLength(255),
                TextInput::make('legal_name')->label('Denumire juridică')->maxLength(255),
                TextInput::make('cui')->label('CUI')->maxLength(16)->regex('/^(RO)?\s?[0-9]{2,10}$/i')
                    ->validationMessages(['regex' => 'CUI-ul are între 2 și 10 cifre, opțional cu prefixul RO.']),
                TextInput::make('website')->label('Site web')->url()->maxLength(500)->startsWith(['https://', 'http://'])->placeholder('https://'),
                Select::make('industry_category')->label('Categorie de activitate')->options(fn (): array => IndustryCatalog::options()),
                TextInput::make('industry')->label('Domeniu de activitate (descriere)')->maxLength(255),
                TextInput::make('locality')->label('Localitate')->maxLength(128),
                TextInput::make('county')->label('Județ')->maxLength(128),
                TextInput::make('address')->label('Adresă')->maxLength(500)->columnSpanFull(),
            ]),
            Section::make('Contact general al companiei')
                ->description('Se păstrează doar adrese generale de companie (de tip office@, contact@, info@). Adresele nominale ale persoanelor nu se stochează. O adresă publicată pe un site nu reprezintă un acord pentru comunicări comerciale.')
                ->columns(2)->schema([
                    TextInput::make('general_email')->label('E-mail general')->email()->maxLength(255)
                        ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                            if (filled($value) && ! app(EmailClassifier::class)->isGeneric((string) $value)) {
                                $fail('Adresa pare a fi a unei persoane sau nu poate fi clasificată ca adresă generală. Introduceți doar adrese generale de companie.');
                            }
                        }),
                    TextInput::make('phone')->label('Telefon')->tel()->maxLength(32)->regex('/^\+?[0-9 ()\/.\-]{6,32}$/')
                        ->validationMessages(['regex' => 'Introduceți un număr de telefon valid (cifre, spații, +).']),
                ]),
            Section::make('Sursa datelor')->columns(2)->schema([
                TextInput::make('source_url')->label('Sursa (adresa paginii publice)')->url()->maxLength(500)->startsWith(['https://', 'http://'])
                    ->helperText('Pagina publică din care provin datele. Dacă lipsește, se folosește site-ul companiei.'),
                Textarea::make('notes')->label('Observații interne')->rows(3)->maxLength(5000),
            ]),
            Section::make('Ciornă de propunere')
                ->description('Ciorna nu se trimite automat. Contactarea unui prospect necesită aprobarea unui administrator.')
                ->visibleOn('edit')
                ->schema([
                    TextInput::make('proposal_subject')->label('Subiect')->maxLength(255),
                    Textarea::make('proposal_draft')->label('Text')->rows(12)->maxLength(10000),
                ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Companie')->columns(4)->schema([
                TextEntry::make('company_name')->label('Denumire')->weight('bold'),
                TextEntry::make('status')->label('Stare')->badge(),
                TextEntry::make('score')->label('Scor de oportunitate')->badge()->suffix(' / 100')
                    ->color(fn (Prospect $record): string => self::scoreColor($record->score)),
                TextEntry::make('contact_eligibility')->label('Eligibilitate contact')->badge(),
                TextEntry::make('legal_name')->label('Denumire juridică')->placeholder('–'),
                TextEntry::make('cui')->label('CUI')->placeholder('–'),
                TextEntry::make('industry_category')->label('Categorie')->placeholder('–')
                    ->formatStateUsing(fn (?string $state): string => IndustryCatalog::label($state)),
                TextEntry::make('industry')->label('Domeniu')->placeholder('–'),
                TextEntry::make('locality')->label('Localitate')->placeholder('–'),
                TextEntry::make('county')->label('Județ')->placeholder('–'),
                TextEntry::make('address')->label('Adresă')->placeholder('–')->columnSpan(2),
                TextEntry::make('website')->label('Site web')->placeholder('–')
                    ->url(fn (Prospect $record): ?string => self::safeUrl($record->website), shouldOpenInNewTab: true),
                TextEntry::make('general_email')->label('E-mail general')->placeholder('–')->copyable(),
                TextEntry::make('phone')->label('Telefon')->placeholder('–'),
                TextEntry::make('customer.display_name')->label('Client asociat')->placeholder('–'),
            ]),
            Section::make('Proveniența datelor')->columns(4)->schema([
                TextEntry::make('source_key')->label('Sursă')->placeholder('–'),
                TextEntry::make('source_url')->label('Adresa sursei')->placeholder('–')->columnSpan(2)
                    ->url(fn (Prospect $record): ?string => self::safeUrl($record->source_url), shouldOpenInNewTab: true),
                TextEntry::make('data_verified_at')->label('Date verificate la')->dateTime('d.m.Y H:i')->placeholder('neverificate'),
                TextEntry::make('reviewer.name')->label('Verificat de')->placeholder('–'),
                TextEntry::make('reviewed_at')->label('Verificat la')->dateTime('d.m.Y H:i')->placeholder('–'),
            ]),
            Section::make('De ce este o oportunitate')->schema([
                TextEntry::make('opportunity_reason')->hiddenLabel()->placeholder('Prospectul nu a fost încă evaluat.'),
                View::make('filament.growth.score-breakdown')->viewData(fn (Prospect $record): array => [
                    'breakdown' => (array) $record->score_breakdown,
                    'services' => (array) $record->relevant_services,
                ]),
            ]),
            Section::make('Dovezi și surse')
                ->description('Fiecare informație provine dintr-o sursă publică și are data verificării. Nu se fac estimări (de exemplu dimensiunea flotei).')
                ->schema([
                    View::make('filament.growth.evidence')->viewData(fn (Prospect $record): array => ['evidence' => (array) $record->evidence]),
                ]),
            Section::make('Ciornă de propunere')
                ->description('Ciornă – nu a fost trimisă. Poate fi editată; trimiterea oricărui mesaj necesită aprobarea unui administrator.')
                ->schema([
                    TextEntry::make('proposal_subject')->label('Subiect')->placeholder('–'),
                    TextEntry::make('proposal_draft')->label('Text')->placeholder('Nu există încă o ciornă.')
                        ->formatStateUsing(fn (?string $state): string => (string) $state)
                        ->extraAttributes(['style' => 'white-space:pre-wrap']),
                ]),
            Section::make('Observații interne')->visible(fn (Prospect $record): bool => filled($record->notes))->schema([
                TextEntry::make('notes')->hiddenLabel()->extraAttributes(['style' => 'white-space:pre-wrap']),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('score', 'desc')
            ->columns([
                TextColumn::make('company_name')->label('Companie')->searchable(['company_name', 'legal_name', 'cui', 'domain'])->sortable()
                    ->description(fn (Prospect $record): ?string => $record->domain),
                TextColumn::make('score')->label('Scor')->badge()->sortable()
                    ->color(fn (Prospect $record): string => self::scoreColor($record->score)),
                TextColumn::make('status')->label('Stare')->badge()->sortable(),
                TextColumn::make('industry_category')->label('Domeniu')->placeholder('–')
                    ->formatStateUsing(fn (?string $state): string => IndustryCatalog::label($state)),
                TextColumn::make('locality')->label('Localitate')->placeholder('–')->sortable()
                    ->description(fn (Prospect $record): ?string => $record->county),
                TextColumn::make('contact_eligibility')->label('Eligibilitate contact')->badge(),
                TextColumn::make('source_key')->label('Sursă')->placeholder('–')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('data_verified_at')->label('Verificat la')->dateTime('d.m.Y H:i')->placeholder('–')->sortable()->toggleable(),
                TextColumn::make('created_at')->label('Adăugat la')->dateTime('d.m.Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Stare')->options(ProspectStatus::options())->multiple(),
                SelectFilter::make('contact_eligibility')->label('Eligibilitate contact')->options(ContactEligibility::options()),
                SelectFilter::make('industry_category')->label('Domeniu')->options(fn (): array => IndustryCatalog::options()),
                SelectFilter::make('locality')->label('Localitate')
                    ->options(fn (): array => Prospect::query()->whereNotNull('locality')->distinct()->orderBy('locality')->limit(200)->pluck('locality', 'locality')->all()),
                Filter::make('min_score')->label('Scor minim')
                    ->schema([TextInput::make('min_score')->label('Scor minim')->numeric()->integer()->minValue(0)->maxValue(100)])
                    ->query(fn (Builder $query, array $data): Builder => is_numeric($data['min_score'] ?? null)
                        ? $query->where('score', '>=', (int) $data['min_score'])
                        : $query)
                    ->indicateUsing(fn (array $data): ?string => is_numeric($data['min_score'] ?? null) ? 'Scor ≥ '.(int) $data['min_score'] : null),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    /** Only http(s) links are ever rendered as clickable. */
    public static function safeUrl(?string $url): ?string
    {
        return is_string($url) && preg_match('#^https?://#i', $url) ? $url : null;
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\NotesRelationManager::class,
            RelationManagers\CommunicationsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProspects::route('/'),
            'create' => Pages\CreateProspect::route('/create'),
            'import' => Pages\ImportProspects::route('/import'),
            'view' => Pages\ViewProspect::route('/{record}'),
            'edit' => Pages\EditProspect::route('/{record}/edit'),
        ];
    }
}
