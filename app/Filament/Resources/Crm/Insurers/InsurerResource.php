<?php

namespace App\Filament\Resources\Crm\Insurers;

use App\Filament\Resources\Crm\Concerns\RequiresSettingsManage;
use App\Models\Claim;
use App\Models\Insurer;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Internal list of insurance companies used when filling in claim files. It is a working list only –
 * it never implies a partnership and is not shown on the public site.
 */
class InsurerResource extends Resource
{
    use \App\Support\Filament\SentenceCaseLabels;

    use RequiresSettingsManage;

    protected static ?string $model = Insurer::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static string|\UnitEnum|null $navigationGroup = 'Daune';

    protected static ?int $navigationSort = 20;

    protected static ?string $modelLabel = 'asigurător';

    protected static ?string $pluralModelLabel = 'asigurători';

    protected static ?string $navigationLabel = 'Asigurători';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Denumire')->required()->maxLength(255)->unique(ignoreRecord: true)
                ->helperText('Listă de lucru internă pentru completarea dosarelor. Nu reprezintă și nu sugerează un parteneriat cu asigurătorul.'),
            Toggle::make('is_active')->label('Activ (apare în lista de selecție)')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Denumire')->searchable()->sortable(),
                IconColumn::make('is_active')->label('Activ')->boolean(),
                TextColumn::make('claims_count')->label('Dosare')->alignEnd()
                    ->state(fn (Insurer $record): int => Claim::withTrashed()->where('insurer_id', $record->getKey())->count()),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->modalDescription('Dosarele existente păstrează denumirea asigurătorului ca text.')
                    ->before(function (Insurer $record): void {
                        // keep the name on existing claims (FK is set to null on delete)
                        Claim::withTrashed()->where('insurer_id', $record->getKey())->whereNull('insurer_name')->update(['insurer_name' => $record->name]);
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageInsurers::route('/')];
    }
}
