<?php

namespace App\Filament\Resources\Crm\Quotes\RelationManagers;

use App\Filament\Resources\Crm\Shared\OwnedRelationManager;
use App\Models\QuoteVersion;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Version history: every send and every post-send edit is an immutable snapshot (Quote::snapshot()).
 */
class VersionsRelationManager extends OwnedRelationManager
{
    protected static string $relationship = 'versions';

    protected static ?string $title = 'Istoric versiuni';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('creator'))
            ->defaultSort('version', 'desc')
            ->columns([
                TextColumn::make('version')->label('Versiune')->formatStateUsing(fn ($state): string => 'v'.$state)->weight('bold'),
                TextColumn::make('created_at')->label('Salvată la')->dateTime('d.m.Y H:i'),
                TextColumn::make('creator.name')->label('De către')->placeholder('–'),
                TextColumn::make('total')->label('Total (cu TVA)')->alignEnd()
                    ->state(fn (QuoteVersion $record): string => Money::format($record->snapshot['quote']['total'] ?? 0)),
                TextColumn::make('lines')->label('Poziții')->alignEnd()->state(fn (QuoteVersion $record): int => count($record->snapshot['items'] ?? [])),
            ])
            ->recordActions([
                Action::make('show')->label('Vezi versiunea')->icon('heroicon-o-eye')
                    ->modalHeading(fn (QuoteVersion $record): string => 'Versiunea v'.$record->version)
                    ->modalSubmitAction(false)->modalCancelActionLabel('Închide')
                    ->modalContent(fn (QuoteVersion $record) => view('filament.crm.quote-version', [
                        'quote' => $record->snapshot['quote'] ?? [],
                        'items' => $record->snapshot['items'] ?? [],
                        'totals' => Money::totals($record->snapshot['items'] ?? [], $record->snapshot['quote']['discount_total'] ?? 0, $record->snapshot['quote']['vat_rate'] ?? null),
                    ])),
            ]);
    }
}
