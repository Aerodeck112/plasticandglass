<?php

namespace App\Filament\Resources\System;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\System\AuditPresenter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sistem → Jurnal de audit. Strictly read-only (no create / edit / delete), gated by `audit_log.view`.
 */
class AuditLogResource extends SystemResource
{
    protected static ?string $model = AuditLog::class;

    protected static string $permissionModule = 'audit_log';

    protected static array $disabledAbilities = ['create', 'update', 'delete'];

    protected static ?string $slug = 'system/audit-log';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?int $navigationSort = 40;

    protected static ?string $modelLabel = 'înregistrare de audit';

    protected static ?string $pluralModelLabel = 'jurnal de audit';

    protected static ?string $navigationLabel = 'Jurnal de audit';

    protected static bool $isGloballySearchable = false;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->columns([
                TextColumn::make('created_at')->label('Data')->dateTime('d.m.Y H:i:s')->sortable(),
                TextColumn::make('user.name')->label('Utilizator')->placeholder('sistem / vizitator')->searchable(),
                TextColumn::make('action')->label('Acțiune')->badge()->searchable()
                    ->formatStateUsing(fn (string $state): string => AuditPresenter::actionLabel($state))
                    ->color(fn (string $state): string => AuditPresenter::actionColor($state))
                    ->tooltip(fn (string $state): string => $state),
                TextColumn::make('subject_type')->label('Obiect')
                    ->formatStateUsing(fn (?string $state, AuditLog $record): string => AuditPresenter::subjectLabel($state, $record->subject_id))
                    ->placeholder('–'),
                TextColumn::make('ip')->label('IP')->toggleable()->placeholder('–'),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('user_id')->label('Utilizator')->searchable()
                    ->options(fn (): array => User::query()->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('action')->label('Acțiune')->searchable()
                    ->options(fn (): array => AuditLog::query()->distinct()->orderBy('action')->limit(500)->pluck('action')
                        ->mapWithKeys(fn (string $action): array => [$action => AuditPresenter::actionLabel($action).' ('.$action.')'])->all()),
                SelectFilter::make('subject_type')->label('Tip obiect')
                    ->options(fn (): array => AuditLog::query()->whereNotNull('subject_type')->distinct()->orderBy('subject_type')->pluck('subject_type')
                        ->mapWithKeys(fn (string $type): array => [$type => AuditPresenter::typeLabel($type)])->all()),
                Filter::make('subject_id')->label('ID obiect')
                    ->schema([TextInput::make('subject_id')->label('ID obiect')->numeric()->integer()])
                    ->query(fn (Builder $query, array $data): Builder => filled($data['subject_id'] ?? null) ? $query->where('subject_id', (int) $data['subject_id']) : $query)
                    ->indicateUsing(fn (array $data): ?string => filled($data['subject_id'] ?? null) ? 'ID obiect: '.$data['subject_id'] : null),
                Filter::make('period')->label('Perioadă')
                    ->schema([
                        DatePicker::make('from')->label('De la')->native(false)->displayFormat('d.m.Y'),
                        DatePicker::make('until')->label('Până la')->native(false)->displayFormat('d.m.Y'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->where('created_at', '>=', \Illuminate\Support\Carbon::parse($date)->startOfDay()))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->where('created_at', '<=', \Illuminate\Support\Carbon::parse($date)->endOfDay())))
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        if ($data['from'] ?? null) {
                            $indicators[] = 'De la '.\Illuminate\Support\Carbon::parse($data['from'])->format('d.m.Y');
                        }

                        if ($data['until'] ?? null) {
                            $indicators[] = 'Până la '.\Illuminate\Support\Carbon::parse($data['until'])->format('d.m.Y');
                        }

                        return $indicators;
                    }),
            ])
            ->recordActions([
                Action::make('details')
                    ->label('Detalii')
                    ->icon('heroicon-o-eye')
                    ->modalHeading(fn (AuditLog $record): string => AuditPresenter::actionLabel($record->action))
                    ->modalContent(fn (AuditLog $record) => view('filament.system.audit-diff', [
                        'log' => $record,
                        'rows' => AuditPresenter::diff($record),
                        'meta' => AuditPresenter::flatten((array) $record->meta),
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Închide'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => AuditLogResource\Pages\ListAuditLogs::route('/'),
        ];
    }
}
