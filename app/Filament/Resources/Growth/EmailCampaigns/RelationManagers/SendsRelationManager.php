<?php

namespace App\Filament\Resources\Growth\EmailCampaigns\RelationManagers;

use App\Enums\EmailSendStatus;
use App\Models\EmailSend;
use App\Services\EmailMarketing\RecipientEligibility;
use Filament\Facades\Filament;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Read-only list of the recipients of a campaign, including every excluded contact with the reason.
 */
class SendsRelationManager extends RelationManager
{
    protected static string $relationship = 'sends';

    protected static ?string $title = 'Destinatari';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) Filament::auth()->user()?->can('email_marketing.view');
    }

    public function getAuthorizationResponse(string $action, ?Model $record = null): Response
    {
        return in_array($action, ['viewAny', 'view'], true) && Filament::auth()->user()?->can('email_marketing.view')
            ? Response::allow()
            : Response::deny();
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->columns([
                TextColumn::make('email')->label('E-mail')->searchable(),
                TextColumn::make('status')->label('Stare')->badge(),
                TextColumn::make('skip_reason')->label('Motivul excluderii')->placeholder('–')
                    ->formatStateUsing(fn (?string $state): string => RecipientEligibility::reasonLabel($state)),
                TextColumn::make('sent_at')->label('Trimis')->dateTime('d.m.Y H:i')->placeholder('–'),
                TextColumn::make('opened_at')->label('Deschis')->dateTime('d.m.Y H:i')->placeholder('–'),
                TextColumn::make('clicked_at')->label('Click')->dateTime('d.m.Y H:i')->placeholder('–'),
                TextColumn::make('error')->label('Eroare')->placeholder('–')->limit(60)->toggleable(),
            ])
            ->filters([SelectFilter::make('status')->label('Stare')->options(EmailSendStatus::options())]);
    }
}
