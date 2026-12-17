<?php

namespace App\Filament\Resources\Crm\Shared;

use App\Enums\CommunicationChannel;
use App\Enums\CommunicationDirection;
use App\Mail\Crm\CustomerMessageMail;
use App\Models\Communication;
use App\Models\Customer;
use App\Models\Lead;
use App\Services\Crm\Support\CrmMail;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Communication history of a record: log a call / e-mail / note, or send an e-mail to the customer from the CRM
 * (transactional mailer, queued) – every message is stored as a Communication.
 */
class CommunicationsRelationManager extends OwnedRelationManager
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
                    ->schema([
                        Select::make('channel')->label('Canal')->required()->default(CommunicationChannel::Phone->value)
                            ->options(collect(CommunicationChannel::cases())->reject(fn ($c) => $c === CommunicationChannel::System)
                                ->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()),
                        Select::make('direction')->label('Sens')->required()->options(CommunicationDirection::options())
                            ->default(CommunicationDirection::Out->value),
                        TextInput::make('subject')->label('Subiect')->maxLength(255),
                        Textarea::make('body')->label('Rezumat / conținut')->rows(4)->required()->maxLength(10000),
                        DateTimePicker::make('occurred_at')->label('Data')->seconds(false)->default(fn () => now())->required(),
                    ])
                    ->action(function (array $data): void {
                        $this->store($data);
                        Notification::make()->title('Comunicarea a fost înregistrată.')->success()->send();
                    }),
                Action::make('sendEmail')->label('Trimite e-mail clientului')->icon('heroicon-o-envelope')->color('primary')
                    ->authorize(fn (): bool => $this->getAuthorizationResponse('create')->allowed())
                    ->schema([
                        TextInput::make('to')->label('Către')->email()->required()->default(fn (): ?string => $this->defaultRecipient()),
                        TextInput::make('subject')->label('Subiect')->required()->maxLength(255),
                        Textarea::make('body')->label('Mesaj')->rows(8)->required()->maxLength(10000),
                    ])
                    ->action(function (array $data): void {
                        $owner = $this->getOwnerRecord();
                        $reference = $owner->reference ?? $owner->number ?? null;

                        CrmMail::mailer()->to($data['to'])->queue(new CustomerMessageMail($data['subject'], $data['body'], $reference));

                        $this->store([
                            'channel' => CommunicationChannel::Email->value,
                            'direction' => CommunicationDirection::Out->value,
                            'subject' => $data['subject'],
                            'body' => $data['body'],
                            'occurred_at' => now(),
                            'meta' => ['to' => $data['to'], 'sent_from_crm' => true],
                        ]);

                        audit('communication.email_sent', $owner, ['to' => $data['to']]);
                        Notification::make()->title('E-mailul a fost pus în coada de trimitere.')->success()->send();
                    }),
            ])
            ->recordActions([DeleteAction::make()]);
    }

    /** @param array<string, mixed> $data */
    protected function store(array $data): Communication
    {
        $owner = $this->getOwnerRecord();

        $communication = Communication::query()->create([
            'related_type' => $owner->getMorphClass(),
            'related_id' => $owner->getKey(),
            'customer_id' => $owner instanceof Customer ? $owner->getKey() : ($owner->customer_id ?? null),
            'user_id' => auth()->id(),
        ] + $data);

        // The first logged contact marks the lead as contacted (it leaves the "uncontacted" list).
        if ($owner instanceof Lead && $owner->contacted_at === null) {
            $owner->forceFill(['contacted_at' => $communication->occurred_at ?? now()])->save();
        }

        return $communication;
    }

    protected function defaultRecipient(): ?string
    {
        $owner = $this->getOwnerRecord();

        return $owner instanceof Customer
            ? $owner->email
            : ($owner->customer?->email ?: ($owner->contact_email ?? null));
    }

    protected function ownerHasCustomer(Model $owner): bool
    {
        return $owner instanceof Customer || isset($owner->customer_id);
    }
}
