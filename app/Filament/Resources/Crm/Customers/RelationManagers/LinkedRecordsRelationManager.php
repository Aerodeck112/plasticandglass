<?php

namespace App\Filament\Resources\Crm\Customers\RelationManagers;

use App\Filament\Resources\Crm\Shared\OwnedRelationManager;
use App\Support\Money;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Read-only tab listing records of another module that belong to the customer. The tab is only shown – and rows
 * only link – when the user holds that module's view permission.
 */
abstract class LinkedRecordsRelationManager extends OwnedRelationManager
{
    protected static string $permission = '';

    /** @var array<int, string> */
    protected static array $with = [];

    public function isReadOnly(): bool
    {
        return true;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return parent::canViewForRecord($ownerRecord, $pageClass) && (bool) auth()->user()?->can(static::$permission);
    }

    /** @return array<int, TextColumn> */
    abstract protected function columnsDefinition(): array;

    abstract protected function urlFor($record): string;

    public function table(Table $table): Table
    {
        abort_unless((bool) auth()->user()?->can(static::$permission), 403);

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(static::$with))
            ->defaultSort('id', 'desc')
            ->recordUrl(fn ($record): string => $this->urlFor($record))
            ->columns($this->columnsDefinition());
    }

    protected function text(string $name, string $label): TextColumn
    {
        return TextColumn::make($name)->label($label);
    }

    protected function money(string $name, string $label): TextColumn
    {
        return TextColumn::make($name)->label($label)->formatStateUsing(fn ($state): string => Money::format($state))->placeholder('–')->alignEnd();
    }

    protected function date(string $name, string $label): TextColumn
    {
        return TextColumn::make($name)->label($label)->date('d.m.Y')->placeholder('–');
    }
}
