<?php

namespace App\Filament\Pages\Crm;

use App\Enums\AppointmentStatus;
use App\Filament\Resources\Crm\Appointments\AppointmentResource;
use App\Models\Appointment;
use App\Services\Crm\AppointmentService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/**
 * Appointment calendar (day / week / month), rendered on the server; a click on a free slot opens the
 * "new appointment" modal, a click on an event opens the edit modal. Same form and the same conflict rules
 * as the appointment resource.
 */
class AppointmentCalendar extends Page
{
    public const MODES = ['day' => 'Zi', 'week' => 'Săptămână', 'month' => 'Lună'];

    public const COLOR_BY = ['assignee' => 'Responsabil', 'department' => 'Departament', 'resource' => 'Resursă'];

    public const FIRST_HOUR = 7;

    public const LAST_HOUR = 20;

    protected const PALETTE = ['#2563eb', '#16a34a', '#d97706', '#dc2626', '#7c3aed', '#0891b2', '#db2777', '#65a30d', '#ea580c', '#475569'];

    protected static ?string $slug = 'crm/calendar';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static string|\UnitEnum|null $navigationGroup = 'CRM';

    protected static ?int $navigationSort = 51;

    protected static ?string $navigationLabel = 'Calendar';

    protected static ?string $title = 'Calendar programări';

    protected string $view = 'filament.crm.pages.appointment-calendar';

    #[Url(as: 'mod')]
    public string $mode = 'week';

    #[Url(as: 'data')]
    public string $date = '';

    #[Url(as: 'culoare')]
    public string $colorBy = 'assignee';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('appointments.view');
    }

    public function mount(): void
    {
        $this->normalise();
    }

    public function updated(): void
    {
        $this->normalise();
    }

    protected function normalise(): void
    {
        $this->mode = array_key_exists($this->mode, self::MODES) ? $this->mode : 'week';
        $this->colorBy = array_key_exists($this->colorBy, self::COLOR_BY) ? $this->colorBy : 'assignee';
        $this->date = $this->current()->toDateString();
    }

    protected function current(): CarbonImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date) === 1) {
            try {
                return CarbonImmutable::createFromFormat('Y-m-d', $this->date)->startOfDay();
            } catch (\Throwable) {
                // fall through to today
            }
        }

        return CarbonImmutable::today();
    }

    public function setMode(string $mode): void
    {
        $this->mode = $mode;
        $this->normalise();
    }

    public function goToday(): void
    {
        $this->date = CarbonImmutable::today()->toDateString();
    }

    public function shift(int $direction): void
    {
        $direction = $direction < 0 ? -1 : 1;
        $current = $this->current();

        $this->date = (match ($this->mode) {
            'day' => $current->addDays($direction),
            'month' => $current->startOfMonth()->addMonthsNoOverflow($direction),
            default => $current->addWeeks($direction),
        })->toDateString();
    }

    public function showDay(string $date): void
    {
        $this->date = $date;
        $this->mode = 'day';
        $this->normalise();
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    protected function range(): array
    {
        $current = $this->current();

        return match ($this->mode) {
            'day' => [$current->startOfDay(), $current->endOfDay()],
            'month' => [$current->startOfMonth()->startOfWeek(), $current->endOfMonth()->endOfWeek()],
            default => [$current->startOfWeek(), $current->endOfWeek()],
        };
    }

    public function heading(): string
    {
        [$from, $to] = $this->range();
        $current = $this->current();

        return match ($this->mode) {
            'day' => ucfirst($current->locale('ro')->isoFormat('dddd, D MMMM YYYY')),
            'month' => ucfirst($current->locale('ro')->isoFormat('MMMM YYYY')),
            default => $from->locale('ro')->isoFormat('D MMM').' – '.$to->locale('ro')->isoFormat('D MMM YYYY'),
        };
    }

    public function colorFor(Appointment $appointment): string
    {
        $key = match ($this->colorBy) {
            'department' => $appointment->department_id,
            'resource' => $appointment->resource_id,
            default => $appointment->assigned_to,
        };

        return $key ? self::PALETTE[((int) $key) % count(self::PALETTE)] : '#9ca3af';
    }

    public function legendLabel(Appointment $appointment): string
    {
        return match ($this->colorBy) {
            'department' => $appointment->department?->name ?? 'Fără departament',
            'resource' => $appointment->resource?->name ?? 'Fără resursă',
            default => $appointment->assignee?->name ?? 'Nealocat',
        };
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('list')->label('Listă')->icon('heroicon-o-table-cells')->color('gray')->url(AppointmentResource::getUrl('index')),
            Action::make('new')->label('Programare nouă')->icon('heroicon-o-plus')
                ->visible(fn (): bool => (bool) auth()->user()?->can('appointments.create'))
                ->action(fn () => $this->openCreate($this->current()->setTime(9, 0)->format('Y-m-d H:i'))),
        ];
    }

    /** Click on a free slot. */
    public function openCreate(string $startsAt): void
    {
        abort_unless(auth()->user()?->can('appointments.create'), 403);

        try {
            $start = CarbonImmutable::parse($startsAt);
        } catch (\Throwable) {
            return;
        }

        $this->mountAction('createAppointment', ['starts_at' => $start->format('Y-m-d H:i:s')]);
    }

    /** Click on an event. */
    public function openEdit(int $appointmentId): void
    {
        abort_unless(auth()->user()?->can('appointments.view'), 403);

        $this->mountAction('editAppointment', ['appointment' => $appointmentId]);
    }

    public function createAppointmentAction(): Action
    {
        return Action::make('createAppointment')
            ->modalHeading('Programare nouă')
            ->modalSubmitActionLabel('Salvează programarea')
            ->modalWidth('3xl')
            ->authorize(fn (): bool => (bool) auth()->user()?->can('appointments.create'))
            ->schema(AppointmentResource::formComponents())
            ->fillForm(function (array $arguments): array {
                $start = CarbonImmutable::parse($arguments['starts_at'] ?? now());

                return [
                    'starts_at' => $start->format('Y-m-d H:i:s'),
                    'ends_at' => $start->addMinutes(AppointmentService::defaultDurationMinutes())->format('Y-m-d H:i:s'),
                    'status' => AppointmentStatus::Confirmed->value,
                    'assigned_to' => auth()->id(),
                ];
            })
            ->action(function (array $data, Action $action): void {
                if (AppointmentResource::blocksOnConflict($action->getRawData())) {
                    $action->halt();
                }

                Appointment::query()->create($data + ['created_by' => auth()->id()]);
                Notification::make()->title('Programarea a fost creată.')->success()->send();
            });
    }

    public function editAppointmentAction(): Action
    {
        $canUpdate = fn (): bool => (bool) auth()->user()?->can('appointments.update');

        return Action::make('editAppointment')
            ->modalHeading(fn (array $arguments): string => $canUpdate() ? 'Modifică programarea' : 'Detalii programare')
            ->modalSubmitActionLabel('Salvează')
            ->modalSubmitAction(fn ($action) => $canUpdate() ? $action : false)
            ->modalWidth('3xl')
            ->authorize(fn (): bool => (bool) auth()->user()?->can('appointments.view'))
            ->schema(AppointmentResource::formComponents())
            ->disabledForm(fn (): bool => ! $canUpdate())
            ->fillForm(fn (array $arguments): array => Appointment::query()->findOrFail((int) ($arguments['appointment'] ?? 0))
                ->only(['lead_id', 'work_order_id', 'title', 'starts_at', 'ends_at', 'all_day', 'status', 'customer_id', 'vehicle_id',
                    'service_id', 'assigned_to', 'department_id', 'resource_id', 'reminder_minutes_before', 'description']))
            ->extraModalFooterActions(fn (Action $action): array => [
                Action::make('deleteAppointment')->label('Șterge')->color('danger')->requiresConfirmation()
                    ->visible(fn (): bool => (bool) auth()->user()?->can('appointments.delete'))
                    ->action(function () use ($action): void {
                        abort_unless(auth()->user()?->can('appointments.delete'), 403);
                        Appointment::query()->findOrFail((int) ($action->getArguments()['appointment'] ?? 0))->delete();
                        Notification::make()->title('Programarea a fost ștearsă.')->success()->send();
                    })
                    ->cancelParentActions(),
            ])
            ->action(function (array $data, array $arguments, Action $action) use ($canUpdate): void {
                abort_unless($canUpdate(), 403);

                $appointment = Appointment::query()->findOrFail((int) ($arguments['appointment'] ?? 0));

                if (AppointmentResource::blocksOnConflict($action->getRawData(), $appointment->getKey())) {
                    $action->halt();
                }

                // a changed start time re-arms the reminder
                if ((string) $appointment->starts_at !== (string) CarbonImmutable::parse($data['starts_at'])) {
                    $data['reminder_sent_at'] = null;
                }

                $appointment->update($data);
                Notification::make()->title('Programarea a fost actualizată.')->success()->send();
            });
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        [$from, $to] = $this->range();

        /** @var Collection<int, Appointment> $appointments */
        $appointments = Appointment::query()->between($from, $to)
            ->with(['customer', 'vehicle', 'assignee', 'department', 'resource'])
            ->orderBy('starts_at')->limit(1000)->get();

        $days = [];
        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $days[] = $day;
        }

        $byDay = $appointments->groupBy(fn (Appointment $a): string => $a->starts_at->toDateString());

        $legend = $appointments->mapWithKeys(fn (Appointment $a): array => [$this->legendLabel($a) => $this->colorFor($a)])->sortKeys()->all();

        return [
            'days' => $days,
            'byDay' => $byDay,
            'legend' => $legend,
            'hours' => range(self::FIRST_HOUR, self::LAST_HOUR),
            'today' => CarbonImmutable::today()->toDateString(),
            'currentMonth' => $this->current()->month,
            'canCreate' => (bool) auth()->user()?->can('appointments.create'),
        ];
    }
}
