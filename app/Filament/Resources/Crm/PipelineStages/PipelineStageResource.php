<?php

namespace App\Filament\Resources\Crm\PipelineStages;

use App\Filament\Resources\Crm\Concerns\RequiresSettingsManage;
use App\Models\Lead;
use App\Models\PipelineStage;
use App\Services\Crm\LeadStageService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/**
 * Configurable sales pipeline: reorder, colours, won / lost flags. A stage that still has leads cannot be
 * deleted without moving them to another stage. Managed by users with `settings.manage`.
 */
class PipelineStageResource extends Resource
{
    use \App\Support\Filament\SentenceCaseLabels;

    use RequiresSettingsManage;

    public const COLORS = [
        'gray' => 'Gri', 'info' => 'Albastru', 'primary' => 'Chihlimbar (principal)', 'success' => 'Verde', 'warning' => 'Galben', 'danger' => 'Roșu',
    ];

    protected static ?string $model = PipelineStage::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-funnel';

    protected static string|\UnitEnum|null $navigationGroup = 'CRM';

    protected static ?int $navigationSort = 90;

    protected static ?string $modelLabel = 'etapă';

    protected static ?string $pluralModelLabel = 'etape pipeline';

    protected static ?string $navigationLabel = 'Etape pipeline';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Denumire')->required()->maxLength(255),
            TextInput::make('key')->label('Cheie internă')->required()->maxLength(64)->alphaDash()
                ->unique(ignoreRecord: true)
                ->disabledOn('edit')
                ->helperText('Identificator stabil folosit de automatizări (ex. quote_sent). Nu se poate schimba după creare.'),
            Select::make('color')->label('Culoare')->options(self::COLORS)->required()->default('gray'),
            Toggle::make('is_won')->label('Etapă de câștig (închide lead-ul ca reușit)')
                ->rule(fn (Get $get) => function (string $attribute, $value, \Closure $fail) use ($get): void {
                    if ($value && $get('is_lost')) {
                        $fail('O etapă nu poate fi simultan de câștig și de pierdere.');
                    }
                }),
            Toggle::make('is_lost')->label('Etapă de pierdere (cere motiv)'),
            Toggle::make('is_default')->label('Etapă implicită pentru lead-urile noi'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('leads'))
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->label('Denumire')->badge()->color(fn (PipelineStage $record): string => $record->color ?: 'gray'),
                TextColumn::make('key')->label('Cheie')->color('gray'),
                IconColumn::make('is_default')->label('Implicită')->boolean(),
                IconColumn::make('is_won')->label('Câștig')->boolean(),
                IconColumn::make('is_lost')->label('Pierdere')->boolean(),
                TextColumn::make('leads_count')->label('Lead-uri')->alignEnd(),
            ])
            ->recordActions([
                EditAction::make()->after(fn (PipelineStage $record) => static::syncDefault($record)),
                Action::make('remove')->label('Șterge')->icon('heroicon-o-trash')->color('danger')
                    ->authorize(fn (): bool => static::canDeleteAny())
                    ->modalHeading(fn (PipelineStage $record): string => 'Ștergeți etapa „'.$record->name.'”?')
                    ->modalDescription(fn (PipelineStage $record): string => static::hasLeads($record)
                        ? 'Etapa conține lead-uri. Alegeți etapa în care vor fi mutate înainte de ștergere.'
                        : 'Etapa nu conține lead-uri și poate fi ștearsă.')
                    ->schema(fn (PipelineStage $record): array => static::hasLeads($record) ? [
                        Select::make('move_to')->label('Mută lead-urile în etapa')->required()
                            ->options(PipelineStage::query()->whereKeyNot($record->getKey())->ordered()->pluck('name', 'id')->all()),
                    ] : [])
                    ->requiresConfirmation()
                    ->action(function (PipelineStage $record, array $data): void {
                        if (PipelineStage::query()->count() <= 1) {
                            Notification::make()->title('Trebuie să existe cel puțin o etapă.')->danger()->send();

                            return;
                        }

                        $hasLeads = static::hasLeads($record);
                        if ($hasLeads && blank($data['move_to'] ?? null)) {
                            Notification::make()->title('Etapa conține lead-uri – alegeți etapa de destinație.')->danger()->send();

                            return;
                        }

                        DB::transaction(function () use ($record, $data, $hasLeads): void {
                            if ($hasLeads) {
                                $target = PipelineStage::query()->whereKeyNot($record->getKey())->findOrFail($data['move_to']);
                                $service = app(LeadStageService::class);

                                Lead::withTrashed()->where('pipeline_stage_id', $record->getKey())->chunkById(200, function ($leads) use ($service, $target, $record): void {
                                    foreach ($leads as $lead) {
                                        $service->move($lead, $target, auth()->user(), 'Etapa „'.$record->name.'” a fost ștearsă.');
                                    }
                                });
                            }

                            if ($record->is_default) {
                                PipelineStage::query()->whereKeyNot($record->getKey())->ordered()->first()?->forceFill(['is_default' => true])->save();
                            }

                            audit('pipeline_stage.deleted', null, ['key' => $record->key, 'moved_to' => $data['move_to'] ?? null]);
                            $record->delete();
                        });

                        Notification::make()->title('Etapa a fost ștearsă.')->success()->send();
                    }),
            ]);
    }

    public static function hasLeads(PipelineStage $stage): bool
    {
        return Lead::withTrashed()->where('pipeline_stage_id', $stage->getKey())->exists();
    }

    /** Keeps exactly one default stage. */
    public static function syncDefault(PipelineStage $stage): void
    {
        if ($stage->is_default) {
            PipelineStage::query()->whereKeyNot($stage->getKey())->where('is_default', true)->update(['is_default' => false]);
        } elseif (! PipelineStage::query()->where('is_default', true)->exists()) {
            PipelineStage::query()->ordered()->first()?->forceFill(['is_default' => true])->save();
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManagePipelineStages::route('/'),
        ];
    }
}
