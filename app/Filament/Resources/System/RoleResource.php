<?php

namespace App\Filament\Resources\System;

use App\Filament\Resources\System\Support\PermissionMatrix;
use App\Models\Role;
use App\Models\User;
use App\Services\System\UserAdministration;
use App\Support\Permissions;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Sistem → Roluri și permisiuni.
 *
 *  - `super-admin` is read-only (it bypasses every check anyway),
 *  - system roles (seeded, App\Support\Permissions::ROLES) can be edited but neither renamed nor deleted,
 *  - a role that still has users cannot be deleted,
 *  - a non super-admin can only tick permissions they hold themselves; other permissions of the role are preserved.
 */
class RoleResource extends SystemResource
{
    protected static ?string $model = Role::class;

    protected static string $permissionModule = 'roles';

    protected static ?string $slug = 'system/roles';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-key';

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'label';

    protected static ?string $modelLabel = 'rol';

    protected static ?string $pluralModelLabel = 'roluri';

    protected static ?string $navigationLabel = 'Roluri și permisiuni';

    public static function isSystemRole(Role $role): bool
    {
        return array_key_exists($role->name, Permissions::ROLES);
    }

    public static function usersCount(Role $role): int
    {
        return User::query()->role($role->name)->count();
    }

    protected static function recordAllows(string $ability, Model $record): bool
    {
        if (! $record instanceof Role) {
            return true;
        }

        return match ($ability) {
            'update' => $record->name !== Role::SUPER_ADMIN,
            'delete' => ! static::isSystemRole($record) && static::usersCount($record) === 0,
            default => true,
        };
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('guard_name', Permissions::GUARD);
    }

    /**
     * Permissions the signed-in user may tick in the matrix.
     *
     * @return array<int, string>
     */
    public static function grantable(): array
    {
        $actor = static::actor();

        return $actor ? app(UserAdministration::class)->grantablePermissions($actor) : [];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Rol')->columns(2)->schema([
                TextInput::make('label')->label('Denumire')->required()->maxLength(255),
                TextInput::make('name')->label('Identificator')->required()->maxLength(64)
                    ->regex('/^[a-z][a-z0-9-]*$/')
                    ->validationMessages(['regex' => 'Folosiți doar litere mici, cifre și cratimă (ex. „casierie”).'])
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule) => $rule->where('guard_name', Permissions::GUARD))
                    ->disabled(fn (?Role $record): bool => $record !== null && static::isSystemRole($record))
                    ->helperText('Nume tehnic, stabil. Rolurile de sistem nu pot fi redenumite.'),
                Textarea::make('description')->label('Descriere')->rows(2)->maxLength(500)->columnSpanFull(),
            ]),
            Section::make('Permisiuni')
                ->description(fn (?Role $record): ?string => $record?->name === Role::SUPER_ADMIN
                    ? 'Super Administratorul are întotdeauna toate drepturile; acest rol nu poate fi modificat.'
                    : 'Bifați drepturile acordate de acest rol. Puteți acorda doar drepturi pe care le dețineți.')
                ->schema(fn (?Role $record): array => PermissionMatrix::components(
                    'perm_',
                    $record?->name === Role::SUPER_ADMIN ? null : static::grantable(),
                )),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('permissions'))
            ->columns([
                TextColumn::make('label')->label('Rol')->searchable()->sortable()
                    ->getStateUsing(fn (Role $record): string => $record->display_name)
                    ->description(fn (Role $record): ?string => $record->description),
                TextColumn::make('name')->label('Identificator')->badge()->color('gray')->searchable(),
                TextColumn::make('permissions_count')->label('Permisiuni')->alignCenter()->sortable(),
                TextColumn::make('users_count')->label('Utilizatori')->alignCenter()
                    ->getStateUsing(fn (Role $record): int => static::usersCount($record)),
                IconColumn::make('system')->label('Rol de sistem')->boolean()
                    ->getStateUsing(fn (Role $record): bool => static::isSystemRole($record)),
            ])
            ->defaultSort('id')
            ->recordActions([
                ViewAction::make()->visible(fn (Role $record): bool => ! static::canEdit($record)),
                EditAction::make(),
                DeleteAction::make()
                    ->after(fn (Role $record) => audit('role.deleted', null, ['name' => $record->name, 'label' => $record->label]))
                    ->modalDescription('Rolul este șters definitiv. Doar rolurile create de dumneavoastră și fără utilizatori pot fi șterse.'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => RoleResource\Pages\ListRoles::route('/'),
            'create' => RoleResource\Pages\CreateRole::route('/create'),
            'view' => RoleResource\Pages\ViewRole::route('/{record}'),
            'edit' => RoleResource\Pages\EditRole::route('/{record}/edit'),
        ];
    }
}
