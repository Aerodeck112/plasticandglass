<?php

namespace App\Filament\Resources\System;

use App\Enums\ConsentType;
use App\Models\ConsentLog;
use App\Services\System\AuditPresenter;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Sistem → Registru consimțăminte: append-only proof of consent; read-only viewer (`gdpr.view`).
 */
class ConsentLogResource extends SystemResource
{
    protected static ?string $model = ConsentLog::class;

    protected static string $permissionModule = 'gdpr';

    protected static array $disabledAbilities = ['create', 'update', 'delete'];

    protected static ?string $slug = 'system/consents';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-check-badge';

    protected static ?int $navigationSort = 70;

    protected static ?string $modelLabel = 'consimțământ';

    protected static ?string $pluralModelLabel = 'registru consimțăminte';

    protected static ?string $navigationLabel = 'Registru consimțăminte';

    protected static bool $isGloballySearchable = false;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Data')->dateTime('d.m.Y H:i:s')->sortable(),
                TextColumn::make('type')->label('Tip')->badge()->formatStateUsing(fn (ConsentType $state): string => $state->label()),
                IconColumn::make('granted')->label('Acordat')->boolean(),
                TextColumn::make('email')->label('E-mail')->searchable()->placeholder('–'),
                TextColumn::make('subject_type')->label('Legat de')->placeholder('–')
                    ->formatStateUsing(fn (?string $state, ConsentLog $record): string => AuditPresenter::subjectLabel($state, $record->subject_id)),
                TextColumn::make('policy_version')->label('Versiune document')->placeholder('–'),
                TextColumn::make('source')->label('Sursă')->placeholder('–')->searchable(),
                TextColumn::make('user_agent')->label('Browser')->limit(40)->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('type')->label('Tip')->options(ConsentType::options()),
                TernaryFilter::make('granted')->label('Acordat'),
                Filter::make('period')->label('Perioadă')
                    ->schema([
                        DatePicker::make('from')->label('De la')->native(false)->displayFormat('d.m.Y'),
                        DatePicker::make('until')->label('Până la')->native(false)->displayFormat('d.m.Y'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->where('created_at', '>=', Carbon::parse($date)->startOfDay()))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->where('created_at', '<=', Carbon::parse($date)->endOfDay()))),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ConsentLogResource\Pages\ListConsentLogs::route('/'),
        ];
    }
}
