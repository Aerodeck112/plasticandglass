<?php

namespace App\Filament\Resources\Ai;

use App\Enums\AiChannel;
use App\Enums\AiConversationStatus;
use App\Models\AiConversation;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Conversații: the website chats (public channel only) with human handoff.
 * Internal CRM-assistant chats of staff are private to each user and are not listed here.
 */
class AiConversationResource extends Resource
{
    use \App\Support\Filament\SentenceCaseLabels;

    protected static ?string $model = AiConversation::class;

    protected static ?string $slug = 'ai/conversatii';

    protected static string|UnitEnum|null $navigationGroup = 'Asistent AI';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?int $navigationSort = 10;

    protected static ?string $modelLabel = 'conversație';

    protected static ?string $pluralModelLabel = 'conversații';

    protected static ?string $navigationLabel = 'Conversații';

    public static function userCan(string $ability): bool
    {
        $user = Filament::auth()->user();

        return $user !== null && $user->can('ai_assistant.'.$ability);
    }

    public static function canViewAny(): bool
    {
        return static::userCan('view');
    }

    public static function canView(Model $record): bool
    {
        return static::userCan('view');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('channel', AiChannel::Public->value);
    }

    public static function getNavigationBadge(): ?string
    {
        if (! static::userCan('view')) {
            return null;
        }

        $waiting = static::getEloquentQuery()->where('status', AiConversationStatus::HandoffRequested->value)->count();

        return $waiting > 0 ? (string) $waiting : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Conversații care așteaptă un operator';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('messages')->with(['assignee', 'lead']))
            ->columns([
                TextColumn::make('id')->label('#')->sortable(),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('visitor_name')->label('Vizitator')->placeholder('Anonim')->searchable(),
                TextColumn::make('messages_count')->label('Mesaje')->sortable(),
                TextColumn::make('assignee.name')->label('Operator')->placeholder('—'),
                TextColumn::make('lead.reference')->label('Solicitare')->placeholder('—'),
                IconColumn::make('handoff_at')
                    ->label('Operator solicitat')
                    ->boolean()
                    ->getStateUsing(fn (AiConversation $record): bool => $record->handoff_at !== null),
                TextColumn::make('created_at')->label('Începută')->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('updated_at')->label('Ultima activitate')->since()->sortable(),
            ])
            ->defaultSort('updated_at', 'desc')
            ->poll('30s')
            ->filters([
                SelectFilter::make('status')->label('Status')->options(AiConversationStatus::options()),
                TernaryFilter::make('lead_id')->label('Cu solicitare creată')->nullable(),
                TernaryFilter::make('assigned_to')
                    ->label('Atribuite mie')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->where('assigned_to', Filament::auth()->id()),
                        false: fn (Builder $query): Builder => $query->where(fn (Builder $q) => $q->whereNull('assigned_to')->orWhere('assigned_to', '!=', Filament::auth()->id())),
                    ),
            ])
            ->recordUrl(fn (AiConversation $record): string => static::getUrl('view', ['record' => $record]))
            ->recordActions([
                Action::make('open')
                    ->label('Deschide')
                    ->icon('heroicon-o-eye')
                    ->url(fn (AiConversation $record): string => static::getUrl('view', ['record' => $record])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => AiConversationResource\Pages\ListAiConversations::route('/'),
            'view' => AiConversationResource\Pages\ViewAiConversation::route('/{record}'),
        ];
    }
}
