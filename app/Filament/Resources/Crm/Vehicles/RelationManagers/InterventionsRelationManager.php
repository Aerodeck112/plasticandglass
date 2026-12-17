<?php

namespace App\Filament\Resources\Crm\Vehicles\RelationManagers;

use App\Filament\Resources\Crm\Shared\OwnedRelationManager;
use App\Filament\Resources\Crm\WorkOrders\WorkOrderResource;
use App\Models\WorkOrder;
use App\Support\Money;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Intervention history of a vehicle (its work orders). Read-only; rows link to the work order when the user may see it.
 */
class InterventionsRelationManager extends OwnedRelationManager
{
    protected static string $relationship = 'workOrders';

    protected static ?string $title = 'Istoric intervenții';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (WorkOrder $record): ?string => auth()->user()?->can('work_orders.view') ? WorkOrderResource::getUrl('view', ['record' => $record]) : null)
            ->columns([
                TextColumn::make('number')->label('Număr')->weight('bold'),
                TextColumn::make('title')->label('Lucrare')->wrap(),
                TextColumn::make('status')->label('Stare')->badge(),
                TextColumn::make('mileage_in')->label('Km la intrare')->placeholder('–'),
                TextColumn::make('total_cost')->label('Total')->formatStateUsing(fn ($state): string => Money::format($state))->alignEnd(),
                TextColumn::make('created_at')->label('Deschisă')->dateTime('d.m.Y'),
                TextColumn::make('delivered_at')->label('Predată')->dateTime('d.m.Y')->placeholder('–'),
            ]);
    }
}
