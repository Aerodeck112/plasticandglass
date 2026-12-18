<?php

namespace App\Filament\Resources\Growth\EmailContacts;

use App\Enums\ConsentBasis;
use App\Enums\EmailContactStatus;
use App\Filament\Resources\Growth\Concerns\GrowthAuthorization;
use App\Models\EmailContact;
use App\Models\EmailList;
use App\Models\EmailSuppression;
use App\Services\EmailMarketing\SubscriptionManager;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Creștere → Contacte e-mail. A contact can receive campaigns only when it is subscribed AND has a documented
 * legal basis AND is not on the suppression list. Unsubscribed / bounced / complained contacts cannot be
 * re-subscribed from the admin panel.
 */
class EmailContactResource extends Resource
{
    use \App\Support\Filament\SentenceCaseLabels;

    use GrowthAuthorization;

    protected static ?string $model = EmailContact::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-at-symbol';

    protected static string|\UnitEnum|null $navigationGroup = 'Creștere';

    protected static ?int $navigationSort = 32;

    protected static ?string $modelLabel = 'contact e-mail';

    protected static ?string $pluralModelLabel = 'contacte e-mail';

    protected static ?string $navigationLabel = 'Contacte e-mail';

    public const EDITABLE_STATUSES = [EmailContactStatus::Subscribed, EmailContactStatus::Pending];

    public static function permissionModule(): string
    {
        return 'email_marketing';
    }

    public static function form(Schema $schema): Schema
    {
        $basisOptions = collect(ConsentBasis::cases())->mapWithKeys(fn (ConsentBasis $b) => [$b->value => $b->label()])->all();

        return $schema->components([
            TextInput::make('email')->label('E-mail')->email()->required()->maxLength(255)->unique(ignoreRecord: true)
                ->dehydrateStateUsing(fn (?string $state): string => mb_strtolower(trim((string) $state)))
                ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                    if (EmailSuppression::isSuppressed((string) $value)) {
                        $fail('Adresa se află pe lista de excludere și nu poate fi adăugată.');
                    }
                }),
            TextInput::make('name')->label('Nume')->maxLength(255),
            TextInput::make('company')->label('Companie')->maxLength(255),
            TextInput::make('locality')->label('Localitate')->maxLength(128),
            Select::make('status')->label('Stare')->required()->default(EmailContactStatus::Subscribed->value)
                ->options(collect(self::EDITABLE_STATUSES)->mapWithKeys(fn (EmailContactStatus $s) => [$s->value => $s->label()])->all())
                ->visible(fn (?EmailContact $record): bool => $record === null || in_array($record->status, self::EDITABLE_STATUSES, true))
                ->helperText('„În așteptare” = nu primește mesaje până la confirmarea temeiului.'),
            Select::make('consent_basis')->label('Temei legal')->required()->options($basisOptions)->live()
                ->rule(fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                    if ($value === ConsentBasis::None->value && $get('status') === EmailContactStatus::Subscribed->value) {
                        $fail('Un contact abonat trebuie să aibă un temei legal. Alegeți temeiul sau starea „În așteptare”.');
                    }
                }),
            TextInput::make('consent_source')->label('Sursa temeiului legal')->maxLength(255)->columnSpanFull()
                ->required(fn (Get $get): bool => filled($get('consent_basis')) && $get('consent_basis') !== ConsentBasis::None->value)
                ->helperText('De unde provine acordul / temeiul: formular, contract, eveniment, dată.'),
            Select::make('lists')->label('Liste')->relationship('lists', 'name')->multiple()->preload()->columnSpanFull(),
            TagsInput::make('tags')->label('Etichete')->placeholder('Adaugă etichetă')->columnSpanFull(),
        ]);
    }

    /**
     * Stamp the consent date whenever the legal basis is set or changed.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function withConsentStamp(array $data, ?EmailContact $record = null): array
    {
        $basis = $data['consent_basis'] ?? null;
        $basis = $basis instanceof ConsentBasis ? $basis->value : $basis;

        if ($basis === ConsentBasis::None->value) {
            $data['consent_at'] = null;
        } elseif ($record === null || $record->consent_basis->value !== $basis || $record->consent_at === null) {
            $data['consent_at'] = now();
        }

        return $data;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('email')->label('E-mail')->searchable()->sortable()
                    ->description(fn (EmailContact $record): ?string => trim(implode(' · ', array_filter([$record->name, $record->company]))) ?: null),
                TextColumn::make('status')->label('Stare')->badge(),
                TextColumn::make('consent_basis')->label('Temei legal')->badge()
                    ->description(fn (EmailContact $record): ?string => $record->consent_source ? str($record->consent_source)->limit(50)->toString() : null),
                TextColumn::make('lists.name')->label('Liste')->badge()->color('gray')->placeholder('–'),
                TextColumn::make('locality')->label('Localitate')->placeholder('–')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('bounce_count')->label('Respingeri')->alignEnd()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Adăugat la')->dateTime('d.m.Y H:i')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Stare')->options(EmailContactStatus::options())->multiple(),
                SelectFilter::make('consent_basis')->label('Temei legal')->options(ConsentBasis::options()),
                SelectFilter::make('list')->label('Listă')
                    ->options(fn (): array => EmailList::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('lists', fn (Builder $q) => $q->whereKey($data['value']))
                        : $query),
            ])
            ->recordActions([
                Action::make('history')->label('Istoric')->icon('heroicon-o-clock')->color('gray')
                    ->modalHeading(fn (EmailContact $record): string => 'Istoric – '.$record->email)
                    ->modalSubmitAction(false)->modalCancelActionLabel('Închide')
                    ->modalContent(fn (EmailContact $record) => view('filament.growth.contact-history', [
                        'contact' => $record,
                        'sends' => $record->sends()->with('campaign:id,name')->latest('id')->limit(100)->get(),
                    ])),
                EditAction::make()->mutateDataUsing(fn (array $data, EmailContact $record): array => self::withConsentStamp($data, $record)),
                Action::make('unsubscribe')->label('Dezabonează')->icon('heroicon-o-no-symbol')->color('danger')
                    ->authorize(fn (): bool => self::userCan('update'))
                    ->visible(fn (EmailContact $record): bool => in_array($record->status, self::EDITABLE_STATUSES, true))
                    ->requiresConfirmation()
                    ->modalDescription('Contactul nu va mai primi mesaje comerciale. Dezabonarea nu poate fi anulată din panoul de administrare.')
                    ->action(function (EmailContact $record): void {
                        app(SubscriptionManager::class)->unsubscribe($record, 'admin');
                        audit('email_contact.unsubscribed', $record, ['by' => 'admin']);
                        Notification::make()->title('Contactul a fost dezabonat.')->success()->send();
                    }),
                DeleteAction::make()->modalDescription('Istoricul trimiterilor către acest contact se pierde. Pentru a opri mesajele folosiți „Dezabonează”, nu ștergerea.'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageEmailContacts::route('/')];
    }
}
