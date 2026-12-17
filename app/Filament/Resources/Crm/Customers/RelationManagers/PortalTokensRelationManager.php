<?php

namespace App\Filament\Resources\Crm\Customers\RelationManagers;

use App\Filament\Resources\Crm\Shared\OwnedRelationManager;
use App\Models\PortalToken;
use App\Services\Crm\Support\PortalLink;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Client portal access: generate a magic link (the plain link is shown exactly once – only its hash is stored)
 * and revoke existing links.
 */
class PortalTokensRelationManager extends OwnedRelationManager
{
    protected static string $relationship = 'portalTokens';

    protected static ?string $title = 'Acces portal';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Generat la')->dateTime('d.m.Y H:i'),
                TextColumn::make('creator.name')->label('Generat de')->placeholder('–'),
                TextColumn::make('expires_at')->label('Expiră la')->dateTime('d.m.Y H:i')->placeholder('Fără expirare'),
                TextColumn::make('last_used_at')->label('Ultima utilizare')->dateTime('d.m.Y H:i')->placeholder('Neutilizat'),
                TextColumn::make('state')->label('Stare')->badge()
                    ->state(fn (PortalToken $record): string => $record->revoked_at ? 'Revocat' : ($record->isValid() ? 'Activ' : 'Expirat'))
                    ->color(fn (string $state): string => match ($state) {
                        'Activ' => 'success', 'Revocat' => 'danger', default => 'gray'
                    }),
            ])
            ->headerActions([
                Action::make('generate')->label('Generează link de acces')->icon('heroicon-o-key')
                    ->authorize(fn (): bool => $this->getAuthorizationResponse('create')->allowed())
                    ->schema([
                        Select::make('days')->label('Valabilitate')->required()->default((int) config('platform.portal.token_ttl_days', 30))
                            ->options([7 => '7 zile', 14 => '14 zile', 30 => '30 de zile', 90 => '90 de zile']),
                    ])
                    ->action(function (array $data): void {
                        $customer = $this->getOwnerRecord();
                        [$token, $plain] = PortalToken::issue($customer, expiresAt: now()->addDays((int) $data['days']), by: auth()->user());

                        audit('portal.token_issued', $customer, ['portal_token_id' => $token->getKey(), 'expires_at' => $token->expires_at?->toDateTimeString()]);

                        Notification::make()
                            ->title('Link de acces generat – copiați-l acum')
                            ->body('Linkul se afișează o singură dată și nu mai poate fi recuperat: '.PortalLink::for($plain))
                            ->success()->persistent()->send();
                    }),
            ])
            ->recordActions([
                Action::make('revoke')->label('Revocă')->icon('heroicon-o-no-symbol')->color('danger')->requiresConfirmation()
                    ->authorize(fn (): bool => $this->getAuthorizationResponse('update')->allowed())
                    ->visible(fn (PortalToken $record): bool => $record->isValid())
                    ->action(function (PortalToken $record): void {
                        $record->revoke();
                        audit('portal.token_revoked', $this->getOwnerRecord(), ['portal_token_id' => $record->getKey()]);
                        Notification::make()->title('Linkul de acces a fost revocat.')->success()->send();
                    }),
            ]);
    }
}
