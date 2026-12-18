<?php

namespace App\Filament\Resources\Growth;

use App\Enums\ConsentBasis;
use App\Enums\EmailCampaignStatus;
use App\Filament\Resources\Growth\Concerns\GrowthAuthorization;
use App\Filament\Resources\Growth\EmailCampaigns\Pages;
use App\Filament\Resources\Growth\EmailCampaigns\RelationManagers\SendsRelationManager;
use App\Filament\Resources\Growth\EmailTemplates\EmailTemplateResource;
use App\Models\EmailCampaign;
use App\Models\EmailList;
use App\Models\EmailTemplate;
use App\Services\EmailMarketing\CampaignChecklist;
use App\Services\EmailMarketing\CampaignStats;
use App\Services\EmailMarketing\SegmentBuilder;
use App\Services\Prospecting\IndustryCatalog;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Creștere → Campanii e-mail. A campaign is authored as a draft, approved in a separate step by a user with
 * `email_marketing.approve` and started/scheduled by a user with `email_marketing.send`. Content can only be
 * edited while the campaign is a draft.
 */
class EmailCampaignResource extends Resource
{
    use \App\Support\Filament\SentenceCaseLabels;

    use GrowthAuthorization {
        getAuthorizationResponse as protected moduleAuthorizationResponse;
    }

    protected static ?string $model = EmailCampaign::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static string|\UnitEnum|null $navigationGroup = 'Creștere';

    protected static ?int $navigationSort = 30;

    protected static ?string $modelLabel = 'campanie e-mail';

    protected static ?string $pluralModelLabel = 'campanii e-mail';

    protected static ?string $navigationLabel = 'Campanii e-mail';

    protected static ?string $slug = 'growth/email-campaigns';

    protected static ?string $recordTitleAttribute = 'name';

    public static function permissionModule(): string
    {
        return 'email_marketing';
    }

    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $ability = $action instanceof UnitEnum ? $action->name : $action;

        if ($record instanceof EmailCampaign) {
            if ($ability === 'update' && $record->status !== EmailCampaignStatus::Draft) {
                return Response::deny();
            }

            if ($ability === 'delete' && (! in_array($record->status, [EmailCampaignStatus::Draft, EmailCampaignStatus::Cancelled], true) || $record->sends()->exists())) {
                return Response::deny();
            }
        }

        return static::moduleAuthorizationResponse($action, $record);
    }

    public static function form(Schema $schema): Schema
    {
        $yesNo = ['1' => 'Da', '0' => 'Nu'];

        return $schema->components([
            Section::make('Campanie')->columns(2)->columnSpanFull()->schema([
                Hidden::make('ai_generated')->default(false),
                TextInput::make('name')->label('Denumire internă')->required()->maxLength(255),
                Select::make('list_id')->label('Listă de destinatari')->required()->live()
                    ->options(fn (): array => EmailList::query()->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('template_id')->label('Pornește de la șablonul')->live()
                    ->options(fn (): array => EmailTemplate::query()->where('type', 'marketing')->orderBy('name')->pluck('name', 'id')->all())
                    ->helperText('La alegerea unui șablon, subiectul și conținutul de mai jos sunt înlocuite cu cele ale șablonului.')
                    ->afterStateUpdated(function (?string $state, Set $set): void {
                        if ($template = EmailTemplate::query()->where('type', 'marketing')->find($state)) {
                            $set('subject', $template->subject);
                            $set('html', $template->html);
                            $set('text', $template->text);
                        }
                    }),
                TextInput::make('preheader')->label('Text de previzualizare (preheader)')->maxLength(255),
                TextInput::make('from_name')->label('Nume expeditor (opțional)')->maxLength(255)
                    ->helperText('Gol = numele din Setări → E-mail.'),
                TextInput::make('from_email')->label('Adresă expeditor (opțional)')->email()->maxLength(255)
                    ->helperText('Gol = adresa de marketing din Setări → E-mail. Domeniul trebuie să aibă SPF/DKIM configurate.'),
            ]),
            Section::make('Conținut')->columns(2)->columnSpanFull()->schema(EmailTemplateResource::contentFields()),
            Section::make('Segment (opțional)')
                ->description('Segmentul doar restrânge lista. Indiferent de segment, primesc mesajul numai contactele abonate, cu temei legal și care nu sunt pe lista de excludere.')
                ->columns(3)->columnSpanFull()->schema([
                    Select::make('segment.audience')->label('Public')->live()->placeholder('Toate contactele')
                        ->options(['customers' => 'Doar clienți', 'prospects' => 'Doar prospecte B2B']),
                    Select::make('segment.customer_type')->label('Tip client')->live()->placeholder('Oricare')
                        ->options(['person' => 'Persoană fizică', 'company' => 'Companie']),
                    Select::make('segment.consent_bases')->label('Temei legal')->multiple()->live()
                        ->options(collect(ConsentBasis::cases())->reject(fn (ConsentBasis $b) => $b === ConsentBasis::None)->mapWithKeys(fn (ConsentBasis $b) => [$b->value => $b->label()])->all()),
                    Select::make('segment.has_vehicle')->label('Are vehicul înregistrat')->live()->placeholder('Indiferent')->options($yesNo),
                    Select::make('segment.has_service_history')->label('Are lucrări în istoric')->live()->placeholder('Indiferent')->options($yesNo),
                    TextInput::make('segment.prospect_min_score')->label('Scor minim prospect')->numeric()->integer()->minValue(0)->maxValue(100)->live(onBlur: true),
                    Select::make('segment.prospect_industries')->label('Domenii prospecte')->multiple()->live()->options(fn (): array => IndustryCatalog::options()),
                    TagsInput::make('segment.localities')->label('Localități')->placeholder('Adaugă localitate')->live(),
                    TagsInput::make('segment.tags')->label('Etichete contact')->placeholder('Adaugă etichetă')->live(),
                    TextEntry::make('recipient_count')->label('Destinatari estimați')->columnSpanFull()
                        ->state(function (Get $get): string {
                            if (blank($get('list_id'))) {
                                return 'Alegeți o listă pentru a vedea numărul de destinatari.';
                            }

                            $preview = app(SegmentBuilder::class)->preview((int) $get('list_id'), (array) $get('segment'));

                            return $preview['matched'].' contacte în segment, dintre care '.$preview['mailable'].' pot primi mesajul acum.';
                        }),
                ]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeData(array $data): array
    {
        $segment = array_filter(app(SegmentBuilder::class)->normalize((array) ($data['segment'] ?? [])), fn ($v) => $v !== null && $v !== []);
        $data['segment'] = $segment === [] ? null : $segment;
        $data['ai_generated'] = (bool) ($data['ai_generated'] ?? false);
        unset($data['recipient_count']);

        return $data;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Campanie')->columns(4)->columnSpanFull()->schema([
                TextEntry::make('name')->label('Denumire')->weight('bold'),
                TextEntry::make('status')->label('Stare')->badge(),
                TextEntry::make('emailList.name')->label('Listă')->placeholder('–'),
                TextEntry::make('ai_generated')->label('Ciornă AI')->formatStateUsing(fn (bool $state): string => $state ? 'Da – verificată de un om înainte de aprobare' : 'Nu'),
                TextEntry::make('subject')->label('Subiect')->columnSpan(2),
                TextEntry::make('creator.name')->label('Autor')->placeholder('–'),
                TextEntry::make('approver.name')->label('Aprobată de')->placeholder('neaprobată')
                    ->helperText(fn (EmailCampaign $record): ?string => $record->approved_at?->format('d.m.Y H:i')),
                TextEntry::make('scheduled_at')->label('Programată la')->dateTime('d.m.Y H:i')->placeholder('–'),
                TextEntry::make('started_at')->label('Începută la')->dateTime('d.m.Y H:i')->placeholder('–'),
                TextEntry::make('finished_at')->label('Încheiată la')->dateTime('d.m.Y H:i')->placeholder('–'),
            ]),
            Section::make('Verificări înaintea trimiterii')->columnSpanFull()
                ->visible(fn (EmailCampaign $record): bool => ! in_array($record->status, [EmailCampaignStatus::Sent, EmailCampaignStatus::Cancelled], true))
                ->schema([
                    View::make('filament.growth.checklist')->viewData(fn (EmailCampaign $record, $livewire): array => [
                        'items' => app(CampaignChecklist::class)->run($record, (bool) ($livewire->withDns ?? false)),
                        'withDns' => (bool) ($livewire->withDns ?? false),
                    ]),
                ]),
            Section::make('Rezultate')->columnSpanFull()
                ->visible(fn (EmailCampaign $record): bool => $record->sends()->exists())
                ->schema([
                    View::make('filament.growth.campaign-stats')->viewData(fn (EmailCampaign $record): array => [
                        'summary' => app(CampaignStats::class)->summary($record),
                        'timeline' => app(CampaignStats::class)->timeline($record),
                    ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')->label('Denumire')->searchable()->sortable()
                    ->description(fn (EmailCampaign $record): ?string => $record->subject),
                TextColumn::make('status')->label('Stare')->badge(),
                TextColumn::make('emailList.name')->label('Listă')->placeholder('–'),
                IconColumn::make('ai_generated')->label('AI')->boolean()->toggleable(),
                TextColumn::make('scheduled_at')->label('Programată')->dateTime('d.m.Y H:i')->placeholder('–')->sortable(),
                TextColumn::make('sent')->label('Trimise')->alignEnd()->state(fn (EmailCampaign $record): int => (int) ($record->stats['sent'] ?? 0)),
                TextColumn::make('created_at')->label('Creată la')->dateTime('d.m.Y H:i')->sortable()->toggleable(),
            ])
            ->filters([SelectFilter::make('status')->label('Stare')->options(EmailCampaignStatus::options())->multiple()])
            ->recordActions([ViewAction::make(), EditAction::make(), DeleteAction::make()]);
    }

    public static function getRelations(): array
    {
        return [SendsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmailCampaigns::route('/'),
            'create' => Pages\CreateEmailCampaign::route('/create'),
            'view' => Pages\ViewEmailCampaign::route('/{record}'),
            'edit' => Pages\EditEmailCampaign::route('/{record}/edit'),
        ];
    }
}
