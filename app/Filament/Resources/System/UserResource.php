<?php

namespace App\Filament\Resources\System;

use App\Filament\Resources\System\Support\PermissionMatrix;
use App\Models\Role;
use App\Models\User;
use App\Services\System\LoginThrottle;
use App\Services\System\PasswordPolicy;
use App\Services\System\SessionManager;
use App\Services\System\UserAdministration;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Sistem → Utilizatori. All hierarchy rules live in App\Services\System\UserAdministration.
 */
class UserResource extends SystemResource
{
    protected static ?string $model = User::class;

    protected static string $permissionModule = 'users';

    protected static ?string $slug = 'system/users';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?int $navigationSort = 20;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'utilizator';

    protected static ?string $pluralModelLabel = 'utilizatori';

    protected static ?string $navigationLabel = 'Utilizatori';

    protected static function recordAllows(string $ability, Model $record): bool
    {
        $actor = static::actor();

        if (! $actor || ! $record instanceof User || $ability === 'view') {
            return true;
        }

        $admin = app(UserAdministration::class);

        if (! $admin->canManage($actor, $record)) {
            return false;
        }

        if ($ability === 'delete') {
            return ! $actor->is($record) && ! $admin->isLastActiveSuperAdmin($record);
        }

        return true;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Cont')->columns(2)->schema([
                TextInput::make('name')->label('Nume')->required()->maxLength(255),
                TextInput::make('email')->label('E-mail')->email()->required()->maxLength(255)->unique(ignoreRecord: true),
                TextInput::make('phone')->label('Telefon')->tel()->maxLength(32),
                TextInput::make('password')->label(fn (string $operation): string => $operation === 'create' ? 'Parolă (opțional)' : 'Parolă nouă (opțional)')
                    ->password()->revealable()->autocomplete('new-password')
                    ->rule(fn () => PasswordPolicy::rule())
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->helperText(fn (string $operation): string => $operation === 'create'
                        ? 'Lăsați gol și trimiteți invitația: utilizatorul își alege singur parola.'
                        : 'Lăsați gol pentru a păstra parola actuală. Schimbarea închide toate sesiunile utilizatorului.'),
                Toggle::make('send_invitation')->label('Trimite invitația pe e-mail după creare')->default(true)
                    ->visibleOn('create')->dehydrated(false)->columnSpanFull(),
            ]),
            Section::make('Roluri')
                ->description('Puteți acorda doar roluri ale căror drepturi nu le depășesc pe ale dumneavoastră.')
                ->schema([
                    CheckboxList::make('role_names')->hiddenLabel()->columns(3)
                        ->options(fn (): array => ($actor = static::actor()) ? app(UserAdministration::class)->assignableRoles($actor) : [])
                        ->required()->minItems(1)
                        ->validationMessages(['required' => 'Alegeți cel puțin un rol.']),
                ]),
            Section::make('Configurare individuală')
                ->description('Drepturi suplimentare acordate direct acestui utilizator, în plus față de cele ale rolurilor sale.')
                ->collapsible()->collapsed()
                ->schema(fn (): array => PermissionMatrix::components('direct_', ($actor = static::actor()) ? app(UserAdministration::class)->grantablePermissions($actor) : [])),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('roles'))
            ->columns([
                TextColumn::make('name')->label('Nume')->searchable()->sortable(),
                TextColumn::make('email')->label('E-mail')->searchable()->sortable()->copyable(),
                TextColumn::make('roles.label')->label('Roluri')->badge()
                    ->getStateUsing(fn (User $record): array => $record->roles->map(fn ($role) => $role->label ?: $role->name)->all()),
                IconColumn::make('is_active')->label('Activ')->boolean()->sortable(),
                IconColumn::make('mfa')->label('2FA')->boolean()
                    ->getStateUsing(fn (User $record): bool => app(UserAdministration::class)->hasMfa($record))
                    ->tooltip(fn (User $record): string => app(UserAdministration::class)->hasMfa($record) ? 'Autentificare în doi pași activă' : 'Fără autentificare în doi pași'),
                TextColumn::make('sessions_count')->label('Sesiuni')->alignCenter()
                    ->getStateUsing(fn (User $record): int => app(SessionManager::class)->countForUser($record)),
                TextColumn::make('last_login_at')->label('Ultima autentificare')->dateTime('d.m.Y H:i')->sortable()->placeholder('niciodată'),
                TextColumn::make('created_at')->label('Creat la')->dateTime('d.m.Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            ->filters([
                TernaryFilter::make('is_active')->label('Activ'),
                SelectFilter::make('role')->label('Rol')
                    ->options(fn (): array => Role::query()->orderBy('id')->get()->mapWithKeys(fn (Role $r): array => [$r->name => $r->display_name])->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('roles', fn (Builder $q) => $q->where('name', $data['value']))
                        : $query),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make(static::managementActions()),
            ]);
    }

    /**
     * Actions shared by the table rows and the edit page header.
     *
     * @return array<int, Action>
     */
    public static function managementActions(?string $redirectAfterDelete = null): array
    {
        $manageable = fn (User $record): bool => static::userCan('update')
            && ($actor = static::actor()) !== null
            && app(UserAdministration::class)->canManage($actor, $record);

        $run = function (User $record, callable $operation, string $success): void {
            $actor = static::actor();

            abort_unless($actor !== null && static::userCan('update'), 403);

            try {
                $operation(app(UserAdministration::class), $actor, $record);
            } catch (DomainException $e) {
                Notification::make()->danger()->title($e->getMessage())->send();

                return;
            }

            Notification::make()->success()->title($success)->send();
        };

        return [
            Action::make('sessions')
                ->label('Sesiuni active')
                ->icon('heroicon-o-computer-desktop')
                ->visible($manageable)
                ->url(fn (User $record): string => static::getUrl('sessions', ['record' => $record])),
            Action::make('deactivate')
                ->label('Dezactivează')
                ->icon('heroicon-o-no-symbol')->color('danger')
                ->visible(fn (User $record): bool => $record->is_active && $manageable($record) && ! static::actor()?->is($record))
                ->requiresConfirmation()
                ->modalDescription('Utilizatorul nu se va mai putea autentifica, iar toate sesiunile sale active vor fi închise imediat.')
                ->action(fn (User $record) => $run($record, fn (UserAdministration $a, User $actor, User $u) => $a->deactivate($actor, $u), 'Utilizatorul a fost dezactivat.')),
            Action::make('activate')
                ->label('Activează')
                ->icon('heroicon-o-check-circle')->color('success')
                ->visible(fn (User $record): bool => ! $record->is_active && $manageable($record))
                ->requiresConfirmation()
                ->action(fn (User $record) => $run($record, fn (UserAdministration $a, User $actor, User $u) => $a->activate($actor, $u), 'Utilizatorul a fost activat.')),
            Action::make('sendInvitation')
                ->label('Trimite invitația')
                ->icon('heroicon-o-envelope')
                ->visible(fn (User $record): bool => $record->is_active && $manageable($record))
                ->requiresConfirmation()
                ->modalDescription('Utilizatorul primește pe e-mail un link pentru a-și seta parola.')
                ->action(fn (User $record) => $run($record, fn (UserAdministration $a, User $actor, User $u) => $a->sendInvitation($actor, $u), 'Invitația a fost trimisă.')),
            Action::make('forcePasswordReset')
                ->label('Forțează resetarea parolei')
                ->icon('heroicon-o-key')->color('warning')
                ->visible(fn (User $record): bool => $manageable($record))
                ->requiresConfirmation()
                ->modalDescription('Parola actuală este invalidată, toate sesiunile sunt închise, iar utilizatorul primește pe e-mail un link pentru a alege o parolă nouă.')
                ->action(fn (User $record) => $run($record, fn (UserAdministration $a, User $actor, User $u) => $a->forcePasswordReset($actor, $u), 'Parola a fost invalidată și linkul de resetare a fost trimis.')),
            Action::make('resetMfa')
                ->label('Resetează autentificarea în doi pași')
                ->icon('heroicon-o-device-phone-mobile')->color('warning')
                ->visible(fn (User $record): bool => $manageable($record) && app(UserAdministration::class)->hasMfa($record))
                ->requiresConfirmation()
                ->modalDescription('Aplicația de autentificare și codurile de recuperare sunt șterse. Utilizatorul va configura din nou autentificarea în doi pași. Operațiunea este înregistrată în jurnalul de audit.')
                ->action(fn (User $record) => $run($record, fn (UserAdministration $a, User $actor, User $u) => $a->resetMfa($actor, $u), 'Autentificarea în doi pași a fost resetată.')),
            Action::make('unlockLogin')
                ->label('Deblochează autentificarea')
                ->icon('heroicon-o-lock-open')
                ->visible(fn (User $record): bool => $manageable($record) && app(LoginThrottle::class)->isLocked((string) $record->email))
                ->action(function (User $record): void {
                    abort_unless(static::userCan('update'), 403);

                    app(LoginThrottle::class)->clear((string) $record->email);
                    audit('auth.lockout_cleared', $record);

                    Notification::make()->success()->title('Blocarea a fost ridicată.')->send();
                }),
            Action::make('delete')
                ->label('Șterge')
                ->icon('heroicon-o-trash')->color('danger')
                ->visible(fn (User $record): bool => static::canDelete($record))
                ->requiresConfirmation()
                ->modalDescription('Contul este șters definitiv. Înregistrările create de utilizator rămân, fără autor. De obicei este preferabilă dezactivarea.')
                ->action(function (User $record, $livewire) use ($redirectAfterDelete): void {
                    $actor = static::actor();

                    abort_unless($actor !== null && static::userCan('delete'), 403);

                    try {
                        app(UserAdministration::class)->delete($actor, $record);
                    } catch (DomainException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title('Utilizatorul a fost șters.')->send();

                    if ($redirectAfterDelete !== null) {
                        $livewire->redirect($redirectAfterDelete);
                    }
                }),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => UserResource\Pages\ListUsers::route('/'),
            'create' => UserResource\Pages\CreateUser::route('/create'),
            'edit' => UserResource\Pages\EditUser::route('/{record}/edit'),
            'sessions' => UserResource\Pages\ManageUserSessions::route('/{record}/sessions'),
        ];
    }
}
