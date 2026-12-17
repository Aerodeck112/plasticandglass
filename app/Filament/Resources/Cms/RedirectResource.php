<?php

namespace App\Filament\Resources\Cms;

use App\Filament\Resources\Cms\RedirectResource\RedirectRules;
use App\Filament\Resources\Cms\Support\CmsTable;
use App\Models\Redirect;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class RedirectResource extends CmsResource
{
    protected static ?string $model = Redirect::class;

    protected static string $permissionModule = 'redirects';

    protected static string|UnitEnum|null $navigationGroup = 'SEO';

    protected static ?string $slug = 'seo/redirects';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-uturn-right';

    protected static ?int $navigationSort = 20;

    protected static ?string $recordTitleAttribute = 'from_path';

    protected static ?string $modelLabel = 'redirect';

    protected static ?string $pluralModelLabel = 'redirecturi';

    protected static ?string $navigationLabel = 'Redirecturi';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('from_path')
                ->label('Cale veche (de la)')
                ->required()
                ->maxLength(255)
                ->placeholder('/pagina-veche')
                ->helperText('Cale relativă pe acest site, care începe cu „/”. Parametrii (?…) și slash-ul final sunt ignorați.')
                ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($error = RedirectRules::validateFrom((string) $value)) {
                        $fail($error);
                    }
                })
                ->rule(fn (?Model $record): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
                    $exists = Redirect::query()
                        ->where('from_path', Redirect::normalizePath((string) $value))
                        ->when($record, fn ($query) => $query->whereKeyNot($record->getKey()))
                        ->exists();

                    if ($exists) {
                        $fail(__('cms.redirects.errors.exists'));
                    }
                }),
            TextInput::make('to_url')
                ->label('Destinație (către)')
                ->required()
                ->maxLength(500)
                ->placeholder('/pagina-noua sau https://…')
                ->helperText('Cale relativă („/…”) sau URL complet http(s). Nu sunt acceptate javascript:, data: sau adrese de tip „//…”.')
                ->rule(fn (Get $get, ?Model $record): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get, $record): void {
                    if ($error = RedirectRules::validateTo((string) $value)) {
                        $fail($error);

                        return;
                    }

                    if (RedirectRules::validateFrom((string) $get('from_path')) === null
                        && RedirectRules::createsLoop((string) $get('from_path'), (string) $value, $record?->getKey())) {
                        $fail(__('cms.redirects.errors.loop'));
                    }
                }),
            Select::make('status_code')
                ->label('Tip')
                ->options(RedirectRules::STATUS_CODES)
                ->default(301)
                ->required()
                ->native(false)
                ->helperText('301 pentru mutări definitive (recomandat pentru SEO), 302 pentru redirecționări temporare.'),
            Toggle::make('is_active')->label('Activ')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('from_path')->label('De la')->searchable()->sortable()->copyable(),
                TextColumn::make('to_url')->label('Către')->searchable()->wrap(),
                TextColumn::make('status_code')->label('Tip')->badge()->color(fn (int $state): string => $state === 301 ? 'success' : 'warning'),
                TextColumn::make('hits')->label('Accesări')->numeric()->sortable(),
                TextColumn::make('last_hit_at')->label('Ultima accesare')->dateTime(CmsTable::DATE_FORMAT)->placeholder('niciodată')->sortable(),
                IconColumn::make('is_active')->label('Activ')->boolean(),
                CmsTable::updatedAt(),
            ])
            ->defaultSort('from_path')
            ->filters([
                TernaryFilter::make('is_active')->label('Activ'),
                SelectFilter::make('status_code')->label('Tip')->options(RedirectRules::STATUS_CODES),
                TernaryFilter::make('never_hit')->label('Accesări')
                    ->placeholder('Toate')->trueLabel('Cu accesări')->falseLabel('Fără accesări')
                    ->queries(
                        true: fn ($query) => $query->where('hits', '>', 0),
                        false: fn ($query) => $query->where('hits', 0),
                    ),
            ])
            ->recordActions([
                Action::make('resetHits')
                    ->label('Resetează contorul')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->visible(fn (Redirect $record): bool => $record->hits > 0 && self::userCan('update'))
                    ->requiresConfirmation()
                    ->action(function (Redirect $record): void {
                        abort_unless(self::userCan('update'), 403);
                        $record->update(['hits' => 0, 'last_hit_at' => null]);
                    }),
                EditAction::make(),
            ])
            ->toolbarActions([CmsTable::bulkActions(self::class, 'is_active', 'Activează', 'Dezactivează')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => RedirectResource\Pages\ListRedirects::route('/'),
            'create' => RedirectResource\Pages\CreateRedirect::route('/create'),
            'edit' => RedirectResource\Pages\EditRedirect::route('/{record}/edit'),
        ];
    }
}
