<?php

namespace App\Filament\Resources\System;

use App\Enums\GdprRequestStatus;
use App\Enums\GdprRequestType;
use App\Models\Customer;
use App\Models\GdprRequest;
use App\Services\Gdpr\PersonalDataExporter;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

/**
 * Sistem → Solicitări GDPR. Viewing needs `gdpr.view`; registering a request `gdpr.create`;
 * every workflow action (verify, export, anonymise, resolve) needs `gdpr.process`.
 * Requests are never edited or deleted through the UI: they are a register.
 */
class GdprRequestResource extends SystemResource
{
    protected static ?string $model = GdprRequest::class;

    protected static string $permissionModule = 'gdpr';

    protected static array $disabledAbilities = ['update', 'delete'];

    protected static ?string $slug = 'system/gdpr-requests';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-exclamation';

    protected static ?int $navigationSort = 60;

    protected static ?string $recordTitleAttribute = 'reference';

    protected static ?string $modelLabel = 'solicitare GDPR';

    protected static ?string $pluralModelLabel = 'solicitări GDPR';

    protected static ?string $navigationLabel = 'Solicitări GDPR';

    public static function canProcess(): bool
    {
        return static::userCan('process');
    }

    public static function getNavigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }

        $open = GdprRequest::query()->open()->whereNotNull('verified_at')->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return GdprRequest::query()->open()->where('due_at', '<', now())->exists() ? 'danger' : 'warning';
    }

    /** Create form (a request received by phone, e-mail, letter or in person). */
    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Solicitare')->columns(2)->schema([
                Select::make('type')->label('Tipul solicitării')->options(GdprRequestType::options())->required()->selectablePlaceholder(false)->default(GdprRequestType::Access->value),
                TextInput::make('requester_name')->label('Numele solicitantului')->required()->maxLength(255),
                TextInput::make('email')->label('E-mail')->email()->required()->maxLength(255),
                Toggle::make('send_verification')->label('Trimite acum linkul de verificare pe e-mail')->default(true)->inline(false)->dehydrated(false),
                Textarea::make('details')->label('Detalii')->rows(4)->maxLength(5000)->columnSpanFull(),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Solicitare')->columns(3)->schema([
                TextEntry::make('reference')->label('Referință')->copyable(),
                TextEntry::make('type')->label('Tip')->badge()->formatStateUsing(fn (GdprRequestType $state): string => $state->label()),
                TextEntry::make('status')->label('Stare')->badge()
                    ->formatStateUsing(fn (GdprRequestStatus $state): string => $state->label())
                    ->color(fn (GdprRequestStatus $state): string => $state->color()),
                TextEntry::make('requester_name')->label('Solicitant')->placeholder('–'),
                TextEntry::make('email')->label('E-mail')->copyable(),
                TextEntry::make('created_at')->label('Primită la')->dateTime('d.m.Y H:i'),
                TextEntry::make('due_at')->label('Termen legal (30 de zile)')->dateTime('d.m.Y')
                    ->badge()->color(fn (GdprRequest $record): string => static::dueColor($record))
                    ->formatStateUsing(fn (GdprRequest $record): string => static::dueLabel($record)),
                IconEntry::make('verified')->label('Identitate verificată')->boolean()
                    ->state(fn (GdprRequest $record): bool => $record->verified_at !== null),
                TextEntry::make('verified_at')->label('Verificată la')->dateTime('d.m.Y H:i')->placeholder('–'),
                TextEntry::make('details')->label('Detalii')->placeholder('–')->columnSpanFull()->prose(),
            ]),
            Section::make('Client asociat')->columns(3)->schema([
                TextEntry::make('customer.display_name')->label('Client')->placeholder('Niciun client asociat acestei adrese de e-mail'),
                IconEntry::make('customer_anonymized')->label('Date anonimizate')->boolean()
                    ->state(fn (GdprRequest $record): bool => (bool) $record->customer?->isAnonymized())
                    ->visible(fn (GdprRequest $record): bool => $record->customer !== null),
            ]),
            Section::make('Exporturi de date disponibile')
                ->description('Arhivele sunt șterse automat după '.PersonalDataExporter::RETENTION_DAYS.' zile. Fiecare descărcare este înregistrată în jurnalul de audit.')
                ->visible(fn (GdprRequest $record): bool => static::canProcess() && app(PersonalDataExporter::class)->forRequest($record) !== [])
                ->schema([
                    TextEntry::make('exports')->hiddenLabel()->html()
                        ->state(fn (GdprRequest $record): HtmlString => static::exportsHtml($record)),
                ]),
            Section::make('Rezolvare')->columns(3)
                ->visible(fn (GdprRequest $record): bool => $record->completed_at !== null || filled($record->resolution_notes))
                ->schema([
                    TextEntry::make('handler.name')->label('Rezolvată de')->placeholder('–'),
                    TextEntry::make('completed_at')->label('Închisă la')->dateTime('d.m.Y H:i')->placeholder('–'),
                    TextEntry::make('resolution_notes')->label('Mod de rezolvare')->columnSpanFull()->prose(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'handler']))
            ->columns([
                TextColumn::make('reference')->label('Referință')->searchable()->sortable(),
                TextColumn::make('type')->label('Tip')->badge()->formatStateUsing(fn (GdprRequestType $state): string => $state->label()),
                TextColumn::make('requester_name')->label('Solicitant')->searchable()->placeholder('–'),
                TextColumn::make('email')->label('E-mail')->searchable(),
                TextColumn::make('status')->label('Stare')->badge()
                    ->formatStateUsing(fn (GdprRequestStatus $state): string => $state->label())
                    ->color(fn (GdprRequestStatus $state): string => $state->color()),
                IconColumn::make('verified')->label('Verificată')->boolean()
                    ->getStateUsing(fn (GdprRequest $record): bool => $record->verified_at !== null),
                TextColumn::make('due_at')->label('Termen')->sortable()->badge()
                    ->color(fn (GdprRequest $record): string => static::dueColor($record))
                    ->formatStateUsing(fn (GdprRequest $record): string => static::dueLabel($record)),
                TextColumn::make('handler.name')->label('Responsabil')->placeholder('–')->toggleable(),
                TextColumn::make('created_at')->label('Primită la')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Stare')->options(GdprRequestStatus::options()),
                SelectFilter::make('type')->label('Tip')->options(GdprRequestType::options()),
                Filter::make('overdue')->label('Termen depășit')->toggle()
                    ->query(fn (Builder $query): Builder => $query->open()->where('due_at', '<', now())),
                Filter::make('open')->label('Doar nerezolvate')->toggle()
                    ->query(fn (Builder $query): Builder => $query->open()),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function dueColor(GdprRequest $record): string
    {
        return match (true) {
            $record->completed_at !== null => 'gray',
            $record->isOverdue() => 'danger',
            $record->due_at !== null && $record->due_at->lte(now()->addDays(7)) => 'warning',
            default => 'success',
        };
    }

    public static function dueLabel(GdprRequest $record): string
    {
        $date = $record->due_at?->format('d.m.Y') ?? '–';

        return match (true) {
            $record->completed_at !== null || $record->due_at === null => $date,
            $record->isOverdue() => $date.' – termen depășit',
            default => $date.' – '.trans_choice('system.gdpr.days_left', max(0, (int) ceil(now()->diffInDays($record->due_at, false)))),
        };
    }

    protected static function exportsHtml(GdprRequest $record): HtmlString
    {
        $rows = [];

        foreach (app(PersonalDataExporter::class)->forRequest($record) as $meta) {
            $rows[] = sprintf(
                '<li><a href="%s" style="text-decoration:underline;font-weight:600;">%s</a> – %s, expiră la %s</li>',
                e(route('gdpr.exports.download', ['export' => $meta['id']])),
                e($meta['filename']),
                e(number_format(((int) $meta['size']) / 1024, 1, ',', '.').' KB'),
                e(Carbon::parse($meta['expires_at'])->timezone(config('app.timezone'))->format('d.m.Y H:i')),
            );
        }

        return new HtmlString('<ul style="display:grid;gap:.35rem;">'.implode('', $rows).'</ul>');
    }

    /**
     * URL of the customer edit screen in the CRM (rectification helper), when the CRM resource is available
     * and the user may edit customers.
     */
    public static function customerEditUrl(?Customer $customer): ?string
    {
        if (! $customer) {
            return null;
        }

        try {
            $resource = Filament::getModelResource($customer);

            if ($resource && $resource::hasPage('edit') && $resource::canEdit($customer)) {
                return $resource::getUrl('edit', ['record' => $customer]);
            }
        } catch (\Throwable) {
            // CRM resource not available
        }

        return null;
    }

    public static function getPages(): array
    {
        return [
            'index' => GdprRequestResource\Pages\ListGdprRequests::route('/'),
            'create' => GdprRequestResource\Pages\CreateGdprRequest::route('/create'),
            'view' => GdprRequestResource\Pages\ViewGdprRequest::route('/{record}'),
        ];
    }
}
