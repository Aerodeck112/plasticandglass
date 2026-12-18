<?php

namespace App\Filament\Resources\Growth\EmailSuppressions;

use App\Filament\Resources\Growth\Concerns\GrowthAuthorization;
use App\Models\EmailSuppression;
use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Creștere → Listă de excludere. Addresses here never receive a campaign, whatever list they are on.
 * Entries created by an unsubscribe, a bounce, a complaint or "do not contact" cannot be removed from the panel;
 * only a manual entry (a typo, for instance) can be deleted, by a user with `email_marketing.delete`.
 */
class EmailSuppressionResource extends Resource
{
    use \App\Support\Filament\SentenceCaseLabels;

    use GrowthAuthorization {
        getAuthorizationResponse as protected moduleAuthorizationResponse;
    }

    protected static ?string $model = EmailSuppression::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shield-exclamation';

    protected static string|\UnitEnum|null $navigationGroup = 'Creștere';

    protected static ?int $navigationSort = 35;

    protected static ?string $modelLabel = 'adresă exclusă';

    protected static ?string $pluralModelLabel = 'adrese excluse';

    protected static ?string $navigationLabel = 'Listă de excludere';

    public const REASONS = [
        'manual' => 'Adăugată manual',
        'unsubscribe' => 'Dezabonare',
        'bounce' => 'Respingere (bounce)',
        'complaint' => 'Reclamație de spam',
        'do_not_contact' => 'Prospect marcat „nu contacta”',
    ];

    public static function permissionModule(): string
    {
        return 'email_marketing';
    }

    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $ability = $action instanceof UnitEnum ? $action->name : $action;

        if (in_array($ability, ['update', 'reorder', 'replicate', 'deleteAny', 'forceDelete', 'forceDeleteAny', 'restore', 'restoreAny'], true)) {
            return Response::deny();
        }

        if ($ability === 'delete' && $record instanceof EmailSuppression && $record->reason !== 'manual') {
            return Response::deny();
        }

        return static::moduleAuthorizationResponse($action, $record);
    }

    public static function reasonLabel(?string $reason): string
    {
        return self::REASONS[$reason] ?? ($reason ?: '–');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('email')->label('E-mail')->searchable()->sortable(),
                TextColumn::make('reason')->label('Motiv')->badge()->color('gray')
                    ->formatStateUsing(fn (?string $state): string => self::reasonLabel($state)),
                TextColumn::make('source')->label('Sursă')->placeholder('–'),
                TextColumn::make('created_at')->label('Adăugată la')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->filters([SelectFilter::make('reason')->label('Motiv')->options(self::REASONS)])
            ->recordActions([
                DeleteAction::make()->modalDescription('Ștergeți doar o adresă adăugată din greșeală. După ștergere adresa poate primi din nou campanii dacă este abonată.'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageEmailSuppressions::route('/')];
    }
}
