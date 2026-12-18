<?php

namespace App\Filament\Resources\Crm\ClaimDocumentTypes;

use App\Enums\AttachmentCategory;
use App\Enums\InsuranceType;
use App\Filament\Resources\Crm\Concerns\RequiresSettingsManage;
use App\Models\Attachment;
use App\Models\ClaimDocumentType;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rule;

/**
 * Document types of a claim file and for which insurance types each one is mandatory (drives the checklist).
 */
class ClaimDocumentTypeResource extends Resource
{
    use \App\Support\Filament\SentenceCaseLabels;

    use RequiresSettingsManage;

    protected static ?string $model = ClaimDocumentType::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static string|\UnitEnum|null $navigationGroup = 'Daune';

    protected static ?int $navigationSort = 30;

    protected static ?string $modelLabel = 'tip de document';

    protected static ?string $pluralModelLabel = 'tipuri de documente';

    protected static ?string $navigationLabel = 'Documente necesare';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Denumire')->required()->maxLength(255),
            TextInput::make('key')->label('Cheie internă')->required()->maxLength(64)->alphaDash()->unique(ignoreRecord: true)->disabledOn('edit')
                ->rule(Rule::notIn(array_diff(AttachmentCategory::values(), ['registration', 'estimate'])))
                ->helperText('Folosită drept categorie a fișierelor încărcate. Nu se poate schimba după creare.'),
            Textarea::make('description')->label('Descriere / indicații')->rows(2)->columnSpanFull(),
            CheckboxList::make('required_for')->label('Obligatoriu pentru')->options(InsuranceType::options())->columns(3)
                ->helperText('Tipurile de asigurare pentru care documentul apare ca obligatoriu în lista de verificare a dosarului.'),
            Toggle::make('is_active')->label('Activ')->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->label('Denumire')->description(fn (ClaimDocumentType $record): ?string => $record->description),
                TextColumn::make('key')->label('Cheie')->color('gray'),
                TextColumn::make('required_for')->label('Obligatoriu pentru')->badge()->placeholder('opțional')
                    ->formatStateUsing(fn ($state): string => InsuranceType::tryFrom((string) $state)?->label() ?? (string) $state),
                IconColumn::make('is_active')->label('Activ')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->before(function (ClaimDocumentType $record, DeleteAction $action): void {
                    if (Attachment::query()->where('attachable_type', 'claim')->where('category', $record->key)->exists()) {
                        Notification::make()->title('Tipul are documente încărcate')
                            ->body('Există fișiere încărcate cu acest tip. Dezactivați tipul în loc să îl ștergeți.')->danger()->send();
                        $action->halt();
                    }
                }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageClaimDocumentTypes::route('/')];
    }
}
