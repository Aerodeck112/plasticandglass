<?php

namespace App\Filament\Resources\Growth\Prospects\RelationManagers;

use App\Enums\CommunicationChannel;
use App\Enums\CommunicationDirection;
use App\Enums\ProspectStatus;
use App\Models\Communication;
use App\Models\Prospect;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Log of the contacts with a prospect (phone call, e-mail written from the company mailbox, meeting). This screen
 * only *records* what happened – it never sends anything.
 */
class CommunicationsRelationManager extends ProspectRelationManager
{
    protected static string $relationship = 'communications';

    protected static ?string $title = 'Comunicări';

    protected static ?string $modelLabel = 'comunicare';

    protected static ?string $pluralModelLabel = 'comunicări';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('occurred_at', 'desc')
            ->columns([
                TextColumn::make('occurred_at')->label('Data')->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('channel')->label('Canal')->badge(),
                TextColumn::make('direction')->label('Sens')->badge(),
                TextColumn::make('subject')->label('Subiect')->placeholder('–')->wrap()
                    ->description(fn (Communication $record): ?string => str((string) $record->body)->limit(160)->toString() ?: null),
                TextColumn::make('user.name')->label('Utilizator')->placeholder('–'),
            ])
            ->headerActions([
                Action::make('log')->label('Înregistrează comunicare')->icon('heroicon-o-phone')
                    ->authorize(fn (): bool => $this->getAuthorizationResponse('create')->allowed())
                    ->modalDescription('Înregistrați o discuție sau un mesaj care a avut deja loc. Această acțiune nu trimite nimic.')
                    ->schema([
                        Select::make('channel')->label('Canal')->required()->default(CommunicationChannel::Phone->value)
                            ->options(collect([CommunicationChannel::Phone, CommunicationChannel::Email, CommunicationChannel::InPerson])
                                ->mapWithKeys(fn (CommunicationChannel $c) => [$c->value => $c->label()])->all()),
                        Select::make('direction')->label('Sens')->required()->options(CommunicationDirection::options())
                            ->default(CommunicationDirection::Out->value),
                        TextInput::make('subject')->label('Subiect')->maxLength(255),
                        Textarea::make('body')->label('Rezumat')->rows(4)->required()->maxLength(10000),
                        DateTimePicker::make('occurred_at')->label('Data')->seconds(false)->default(fn () => now())->required()->maxDate(fn () => now()->addMinute()),
                    ])
                    ->action(function (array $data): void {
                        /** @var Prospect $prospect */
                        $prospect = $this->getOwnerRecord();

                        Communication::query()->create([
                            'related_type' => $prospect->getMorphClass(),
                            'related_id' => $prospect->getKey(),
                            'customer_id' => $prospect->customer_id,
                            'user_id' => auth()->id(),
                        ] + $data);

                        // An approved prospect becomes "contacted" / "replied" once a real exchange is logged.
                        $next = match (true) {
                            $data['direction'] === CommunicationDirection::In->value && in_array($prospect->status, [ProspectStatus::Approved, ProspectStatus::Contacted], true) => ProspectStatus::Replied,
                            $data['direction'] === CommunicationDirection::Out->value && $prospect->status === ProspectStatus::Approved => ProspectStatus::Contacted,
                            default => null,
                        };

                        if ($next) {
                            $prospect->forceFill(['status' => $next])->save();
                        }

                        Notification::make()->title('Comunicarea a fost înregistrată.')->success()->send();
                    }),
            ])
            ->recordActions([DeleteAction::make()]);
    }
}
