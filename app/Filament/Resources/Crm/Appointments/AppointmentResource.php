<?php

namespace App\Filament\Resources\Crm\Appointments;

use App\Enums\AppointmentStatus;
use App\Filament\Resources\Crm\Concerns\CrmForm;
use App\Filament\Resources\Crm\Concerns\HasModuleAuthorization;
use App\Models\Appointment;
use App\Models\Department;
use App\Models\Service;
use App\Models\WorkshopResource;
use App\Services\Crm\AppointmentService;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AppointmentResource extends Resource
{
    use \App\Support\Filament\SentenceCaseLabels;

    use HasModuleAuthorization;

    /** Saving over a detected conflict is reserved to users holding this permission (managers / reception). */
    public const OVERRIDE_PERMISSION = 'appointments.delete';

    protected static ?string $model = Appointment::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar';

    protected static string|\UnitEnum|null $navigationGroup = 'CRM';

    protected static ?int $navigationSort = 50;

    protected static ?string $modelLabel = 'programare';

    protected static ?string $pluralModelLabel = 'programări';

    protected static ?string $navigationLabel = 'Programări';

    protected static ?string $recordTitleAttribute = 'title';

    public static function permissionModule(): string
    {
        return 'appointments';
    }

    public static function canOverrideConflicts(): bool
    {
        return (bool) auth()->user()?->can(self::OVERRIDE_PERMISSION);
    }

    /** @return array<int, Component> */
    public static function formComponents(): array
    {
        return [
            Hidden::make('lead_id'),
            Hidden::make('work_order_id'),
            TextInput::make('title')->label('Titlu')->required()->maxLength(255)->columnSpanFull(),
            DateTimePicker::make('starts_at')->label('Început')->seconds(false)->required()->displayFormat('d.m.Y H:i'),
            DateTimePicker::make('ends_at')->label('Sfârșit')->seconds(false)->after('starts_at')->displayFormat('d.m.Y H:i')
                ->helperText('Gol = durata implicită ('.AppointmentService::defaultDurationMinutes().' min).'),
            Toggle::make('all_day')->label('Toată ziua'),
            Select::make('status')->label('Stare')->options(AppointmentStatus::options())->required()->default(AppointmentStatus::Confirmed->value),
            CrmForm::customerSelect(),
            CrmForm::vehicleSelect(),
            Select::make('service_id')->label('Serviciu')->searchable()->preload()
                ->options(fn (): array => Service::query()->orderBy('title')->pluck('title', 'id')->all()),
            CrmForm::userSelect()->default(fn () => auth()->id()),
            Select::make('department_id')->label('Departament')
                ->options(fn (): array => Department::query()->orderBy('sort_order')->pluck('name', 'id')->all()),
            Select::make('resource_id')->label('Resursă atelier (elevator, cabină…)')
                ->options(fn (): array => WorkshopResource::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
            Select::make('reminder_minutes_before')->label('Reamintire')
                ->options([0 => 'Fără reamintire', 30 => 'Cu 30 de minute înainte', 60 => 'Cu o oră înainte', 120 => 'Cu 2 ore înainte',
                    1440 => 'Cu o zi înainte', 2880 => 'Cu 2 zile înainte'])
                ->placeholder('Implicit ('.AppointmentService::defaultReminderMinutes().' min înainte)')
                ->helperText('Clientul primește e-mail (dacă are adresă), iar responsabilul o notificare.'),
            Textarea::make('description')->label('Detalii')->rows(3)->columnSpanFull(),
            Checkbox::make('override_conflict')->label('Salvează chiar dacă există suprapuneri (confirm că am verificat)')
                ->visible(fn (): bool => static::canOverrideConflicts())->dehydrated(false)->columnSpanFull(),
        ];
    }

    /**
     * Conflict detection for the same assignee / workshop resource.
     *
     * @param  array<string, mixed>  $data  raw form data (incl. the non-persisted `override_conflict` flag)
     * @return bool true when saving must be blocked (a notification has been sent)
     */
    public static function blocksOnConflict(array $data, ?int $exceptId = null): bool
    {
        if (blank($data['starts_at'] ?? null) || in_array($data['status'] ?? null, [AppointmentStatus::Cancelled->value, AppointmentStatus::NoShow->value], true)) {
            return false;
        }

        $conflicts = app(AppointmentService::class)->conflicts(
            $data['starts_at'], $data['ends_at'] ?? null,
            filled($data['assigned_to'] ?? null) ? (int) $data['assigned_to'] : null,
            filled($data['resource_id'] ?? null) ? (int) $data['resource_id'] : null,
            $exceptId,
        );

        if ($conflicts->isEmpty()) {
            return false;
        }

        $list = $conflicts->take(5)->map(fn (Appointment $a): string => $a->starts_at->format('d.m H:i').' – '.$a->title
            .($a->resource ? ' ['.$a->resource->name.']' : '').($a->assignee ? ' ('.$a->assignee->name.')' : ''))->implode('; ');

        if (($data['override_conflict'] ?? false) && static::canOverrideConflicts()) {
            audit('appointment.conflict_override', null, ['conflicts' => $conflicts->modelKeys(), 'starts_at' => (string) $data['starts_at']]);
            Notification::make()->title('Programare salvată peste o suprapunere')->body($list)->warning()->send();

            return false;
        }

        Notification::make()->title('Suprapunere de programări')
            ->body('Același responsabil sau aceeași resursă are deja: '.$list.'. '.(static::canOverrideConflicts()
                ? 'Bifați „Salvează chiar dacă există suprapuneri” pentru a continua.'
                : 'Alegeți alt interval, alt responsabil sau altă resursă (doar un manager poate salva peste o suprapunere).'))
            ->danger()->persistent()->send();

        return true;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(self::formComponents())->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'vehicle', 'assignee', 'department', 'resource']))
            ->defaultSort('starts_at', 'desc')
            ->columns([
                TextColumn::make('starts_at')->label('Început')->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('title')->label('Titlu')->searchable()->limit(40),
                TextColumn::make('customer.display_name')->label('Client')->placeholder('–'),
                TextColumn::make('vehicle.plate')->label('Auto')->placeholder('–'),
                TextColumn::make('status')->label('Stare')->badge(),
                TextColumn::make('assignee.name')->label('Responsabil')->placeholder('–'),
                TextColumn::make('department.name')->label('Departament')->placeholder('–')->toggleable(),
                TextColumn::make('resource.name')->label('Resursă')->placeholder('–')->toggleable(),
                TextColumn::make('reminder_sent_at')->label('Reamintire trimisă')->dateTime('d.m.Y H:i')->placeholder('–')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Stare')->options(AppointmentStatus::options())->multiple(),
                SelectFilter::make('assigned_to')->label('Responsabil')->options(fn (): array => CrmForm::users()),
                SelectFilter::make('department_id')->label('Departament')->options(fn (): array => Department::query()->pluck('name', 'id')->all()),
                SelectFilter::make('resource_id')->label('Resursă')->options(fn (): array => WorkshopResource::query()->pluck('name', 'id')->all()),
                Filter::make('today')->label('Azi')->toggle()->query(fn (Builder $query): Builder => $query->whereDate('starts_at', now()->toDateString())),
                Filter::make('period')->label('Perioadă')
                    ->schema([DatePicker::make('from')->label('De la'), DatePicker::make('until')->label('Până la')])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('starts_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('starts_at', '<=', $date))),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAppointments::route('/'),
            'create' => Pages\CreateAppointment::route('/create'),
            'edit' => Pages\EditAppointment::route('/{record}/edit'),
        ];
    }
}
