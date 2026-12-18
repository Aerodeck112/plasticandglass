<?php

namespace App\Filament\Resources\Growth\EmailLists;

use App\Enums\EmailListType;
use App\Filament\Resources\Growth\Concerns\GrowthAuthorization;
use App\Models\EmailList;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Creștere → Liste e-mail.
 */
class EmailListResource extends Resource
{
    use \App\Support\Filament\SentenceCaseLabels;

    use GrowthAuthorization;

    protected static ?string $model = EmailList::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-queue-list';

    protected static string|\UnitEnum|null $navigationGroup = 'Creștere';

    protected static ?int $navigationSort = 31;

    protected static ?string $modelLabel = 'listă de e-mail';

    protected static ?string $pluralModelLabel = 'liste de e-mail';

    protected static ?string $navigationLabel = 'Liste e-mail';

    public static function permissionModule(): string
    {
        return 'email_marketing';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Denumire')->required()->maxLength(255)->unique(ignoreRecord: true),
            Select::make('type')->label('Tip')->required()->options(EmailListType::options())->default(EmailListType::Custom->value),
            Textarea::make('description')->label('Descriere')->rows(3)->maxLength(1000)->columnSpanFull()
                ->helperText('Notați cui se adresează lista și de unde provin contactele.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->modifyQueryUsing(fn ($query) => $query->withCount(['contacts', 'campaigns']))
            ->columns([
                TextColumn::make('name')->label('Denumire')->searchable()->sortable()
                    ->description(fn (EmailList $record): ?string => $record->description ? str($record->description)->limit(90)->toString() : null),
                TextColumn::make('type')->label('Tip')->badge(),
                TextColumn::make('contacts_count')->label('Contacte')->alignEnd()->sortable(),
                TextColumn::make('mailable')->label('Pot primi mesaje')->alignEnd()
                    ->state(fn (EmailList $record): int => $record->contacts()->mailable()->count()),
                TextColumn::make('campaigns_count')->label('Campanii')->alignEnd(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->modalDescription('Contactele nu sunt șterse, doar apartenența lor la această listă.')
                    ->before(function (EmailList $record, DeleteAction $action): void {
                        if ($record->campaigns()->exists()) {
                            Notification::make()->title('Lista este folosită de campanii și nu poate fi ștearsă.')->danger()->send();
                            $action->cancel();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageEmailLists::route('/')];
    }
}
