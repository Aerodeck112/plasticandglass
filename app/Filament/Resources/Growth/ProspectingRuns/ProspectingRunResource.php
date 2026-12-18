<?php

namespace App\Filament\Resources\Growth\ProspectingRuns;

use App\Enums\RunStatus;
use App\Filament\Resources\Growth\Concerns\GrowthAuthorization;
use App\Models\ProspectingRun;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Creștere → Rulări prospectare: read-only log of every pipeline run with its report.
 */
class ProspectingRunResource extends Resource
{
    use \App\Support\Filament\SentenceCaseLabels;

    use GrowthAuthorization {
        getAuthorizationResponse as protected moduleAuthorizationResponse;
    }

    protected static ?string $model = ProspectingRun::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static string|\UnitEnum|null $navigationGroup = 'Creștere';

    protected static ?int $navigationSort = 12;

    protected static ?string $modelLabel = 'rulare de prospectare';

    protected static ?string $pluralModelLabel = 'rulări de prospectare';

    protected static ?string $navigationLabel = 'Rulări prospectare';

    public static function permissionModule(): string
    {
        return 'prospects';
    }

    /** Runs are a log: they can only be read. */
    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $ability = $action instanceof UnitEnum ? $action->name : $action;

        return in_array($ability, ['viewAny', 'view'], true) ? static::moduleAuthorizationResponse($action, $record) : Response::deny();
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Rulare')->columns(5)->schema([
                TextEntry::make('id')->label('Nr.'),
                TextEntry::make('status')->label('Stare')->badge(),
                TextEntry::make('trigger')->label('Pornită')->badge(),
                TextEntry::make('started_at')->label('Început')->dateTime('d.m.Y H:i')->placeholder('–'),
                TextEntry::make('finished_at')->label('Sfârșit')->dateTime('d.m.Y H:i')->placeholder('în curs'),
                TextEntry::make('error')->label('Eroare')->color('danger')->columnSpanFull()
                    ->visible(fn (ProspectingRun $record): bool => filled($record->error)),
            ]),
            Section::make('Raport')
                ->description('Niciun mesaj nu este trimis de o rulare: propunerile generate sunt ciorne care așteaptă verificarea unui administrator.')
                ->schema([
                    View::make('filament.growth.run-report')->viewData(fn (ProspectingRun $record): array => [
                        'stats' => (array) $record->stats,
                        'cost' => (float) $record->cost_estimate,
                        'log' => (string) $record->log,
                    ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->poll('30s')
            ->columns([
                TextColumn::make('id')->label('Nr.')->sortable(),
                TextColumn::make('started_at')->label('Început')->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('finished_at')->label('Sfârșit')->dateTime('d.m.Y H:i')->placeholder('în curs'),
                TextColumn::make('trigger')->label('Pornită')->badge(),
                TextColumn::make('status')->label('Stare')->badge(),
                TextColumn::make('created')->label('Prospecte noi')->alignEnd()->state(fn (ProspectingRun $record): int => (int) ($record->stats['created'] ?? 0)),
                TextColumn::make('scored')->label('Evaluate')->alignEnd()->state(fn (ProspectingRun $record): int => (int) ($record->stats['scored'] ?? 0)),
                TextColumn::make('proposals')->label('Ciorne')->alignEnd()
                    ->state(fn (ProspectingRun $record): int => (int) ($record->stats['proposals_ai'] ?? 0) + (int) ($record->stats['proposals_template'] ?? 0)),
                TextColumn::make('http')->label('Cereri HTTP')->alignEnd()->state(fn (ProspectingRun $record): int => (int) ($record->stats['http_requests'] ?? 0))->toggleable(),
            ])
            ->filters([SelectFilter::make('status')->label('Stare')->options(RunStatus::options())])
            ->recordActions([ViewAction::make()->label('Raport')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProspectingRuns::route('/'),
            'view' => Pages\ViewProspectingRun::route('/{record}'),
        ];
    }
}
