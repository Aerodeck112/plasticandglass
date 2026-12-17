<?php

namespace App\Filament\Resources\Crm\WorkOrders\RelationManagers;

use App\Filament\Resources\Crm\Shared\OwnedRelationManager;
use App\Models\WorkOrderItem;
use App\Support\Money;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

/**
 * Checklist of services & materials: workshop staff tick lines as done directly from the work order page
 * (also on a phone). Lines themselves are edited in the work order form.
 */
class ItemsRelationManager extends OwnedRelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'Servicii și materiale';

    public function table(Table $table): Table
    {
        $canUpdate = $this->getAuthorizationResponse('update')->allowed();

        return $table
            ->paginated(false)
            ->columns([
                ToggleColumn::make('is_done')->label('Efectuat')->disabled(! $canUpdate)
                    ->updateStateUsing(function (WorkOrderItem $record, bool $state) use ($canUpdate): bool {
                        abort_unless($canUpdate, 403);

                        $state
                            ? $record->markDone(auth()->user())
                            : $record->forceFill(['is_done' => false, 'done_by' => null, 'done_at' => null])->save();

                        return $state;
                    }),
                TextColumn::make('description')->label('Descriere')->wrap(),
                TextColumn::make('type')->label('Tip')->badge(),
                TextColumn::make('quantity')->label('Cant.')->alignEnd()
                    ->formatStateUsing(fn ($state, WorkOrderItem $record): string => rtrim(rtrim(number_format((float) $state, 2, ',', '.'), '0'), ',').' '.$record->unit),
                TextColumn::make('unit_price')->label('Preț unitar')->alignEnd()->formatStateUsing(fn ($state): string => Money::format($state)),
                TextColumn::make('line_price')->label('Valoare')->alignEnd()->state(fn (WorkOrderItem $record): string => Money::format($record->line_price)),
                TextColumn::make('doneBy.name')->label('Efectuat de')->placeholder('–')
                    ->description(fn (WorkOrderItem $record): ?string => $record->done_at?->format('d.m.Y H:i')),
            ]);
    }
}
