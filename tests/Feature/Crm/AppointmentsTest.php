<?php

namespace Tests\Feature\Crm;

use App\Enums\AppointmentStatus;
use App\Filament\Pages\Crm\AppointmentCalendar;
use App\Filament\Resources\Crm\Appointments\Pages\CreateAppointment;
use App\Filament\Resources\Crm\Appointments\Pages\EditAppointment;
use App\Filament\Resources\Crm\Appointments\Pages\ListAppointments;
use App\Mail\Crm\AppointmentReminderMail;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\WorkshopResource;
use App\Notifications\Crm\CrmAlertNotification;
use App\Services\Crm\AppointmentService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

class AppointmentsTest extends CrmTestCase
{
    protected function slot(int $hour = 10): Carbon
    {
        return now()->addDays(2)->setTime($hour, 0);
    }

    /** @return array<string, mixed> */
    protected function form(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Montaj parbriz',
            'starts_at' => $this->slot()->format('Y-m-d H:i:s'),
            'ends_at' => $this->slot(11)->format('Y-m-d H:i:s'),
            'status' => 'confirmed',
            'assigned_to' => $this->manager->id,
        ];
    }

    public function test_an_appointment_is_created_and_listed(): void
    {
        $this->asManager();

        Livewire::test(CreateAppointment::class)->fillForm($this->form())->call('create')->assertHasNoFormErrors();

        $appointment = Appointment::query()->firstOrFail();
        $this->assertSame($this->manager->id, $appointment->created_by);
        Livewire::test(ListAppointments::class)->assertCanSeeTableRecords([$appointment]);

        $this->asLimited();
        Livewire::test(ListAppointments::class)->assertForbidden();
        Livewire::test(CreateAppointment::class)->assertForbidden();
    }

    public function test_conflict_for_the_same_assignee_blocks_saving(): void
    {
        Appointment::factory()->create(['starts_at' => $this->slot(), 'ends_at' => $this->slot(11), 'assigned_to' => $this->manager->id, 'status' => 'confirmed']);

        // workshop-lead may create appointments but may not override conflicts
        $this->actingAs($this->userWithRole('workshop-lead'));

        Livewire::test(CreateAppointment::class)
            ->fillForm($this->form(['starts_at' => $this->slot()->addMinutes(30)->format('Y-m-d H:i:s'), 'ends_at' => $this->slot(11)->addMinutes(30)->format('Y-m-d H:i:s')]))
            ->call('create')
            ->assertNotified('Suprapunere de programări');

        $this->assertSame(1, Appointment::query()->count());
    }

    public function test_conflict_for_the_same_resource_is_detected_and_adjacent_slots_are_free(): void
    {
        $resource = WorkshopResource::factory()->create();
        Appointment::factory()->create(['starts_at' => $this->slot(), 'ends_at' => $this->slot(11), 'resource_id' => $resource->id, 'status' => 'confirmed']);
        $service = app(AppointmentService::class);

        $this->assertCount(1, $service->conflicts($this->slot()->addMinutes(15), $this->slot(12), null, $resource->id));
        $this->assertCount(0, $service->conflicts($this->slot(11), $this->slot(12), null, $resource->id), 'back-to-back is not a conflict');
        $this->assertCount(0, $service->conflicts($this->slot(), $this->slot(11), null, WorkshopResource::factory()->create()->id));
    }

    public function test_cancelled_appointments_do_not_conflict(): void
    {
        Appointment::factory()->create(['starts_at' => $this->slot(), 'ends_at' => $this->slot(11), 'assigned_to' => $this->manager->id, 'status' => AppointmentStatus::Cancelled]);

        $this->assertCount(0, app(AppointmentService::class)->conflicts($this->slot(), $this->slot(11), $this->manager->id, null));
    }

    public function test_a_user_with_the_override_permission_can_save_over_a_conflict_explicitly(): void
    {
        Appointment::factory()->create(['starts_at' => $this->slot(), 'ends_at' => $this->slot(11), 'assigned_to' => $this->manager->id, 'status' => 'confirmed']);
        $this->asManager();

        // without ticking the confirmation it is still blocked
        Livewire::test(CreateAppointment::class)->fillForm($this->form())->call('create')->assertNotified('Suprapunere de programări');
        $this->assertSame(1, Appointment::query()->count());

        Livewire::test(CreateAppointment::class)->fillForm($this->form(['override_conflict' => true]))->call('create')->assertHasNoFormErrors();
        $this->assertSame(2, Appointment::query()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'appointment.conflict_override']);
    }

    public function test_editing_ignores_the_appointment_itself_and_rearms_the_reminder(): void
    {
        $appointment = Appointment::factory()->create(['starts_at' => $this->slot(), 'ends_at' => $this->slot(11), 'assigned_to' => $this->manager->id,
            'status' => 'confirmed', 'reminder_sent_at' => now()]);
        $this->asManager();

        Livewire::test(EditAppointment::class, ['record' => $appointment->getKey()])
            ->fillForm(['starts_at' => $this->slot(14)->format('Y-m-d H:i:s'), 'ends_at' => $this->slot(15)->format('Y-m-d H:i:s')])
            ->call('save')->assertHasNoFormErrors();

        $appointment->refresh();
        $this->assertSame(14, $appointment->starts_at->hour);
        $this->assertNull($appointment->reminder_sent_at);
    }

    public function test_calendar_renders_all_modes_navigates_and_colours_events(): void
    {
        $appointment = Appointment::factory()->create(['title' => 'Vopsitorie bară', 'starts_at' => $this->slot(), 'ends_at' => $this->slot(11),
            'assigned_to' => $this->manager->id, 'status' => 'confirmed']);
        $this->asManager();

        $calendar = Livewire::test(AppointmentCalendar::class)->set('date', $this->slot()->toDateString());

        foreach (['day', 'week', 'month'] as $mode) {
            $calendar->call('setMode', $mode)->assertSet('mode', $mode)->assertSee('Vopsitorie bară');
        }

        $calendar->call('setMode', 'day')->call('shift', 1)->assertDontSee('Vopsitorie bară')
            ->call('shift', -1)->assertSee('Vopsitorie bară')
            ->set('colorBy', 'department')->assertSee('Fără departament')
            ->set('colorBy', 'assignee')->assertSee($this->manager->name)
            ->set('mode', 'bogus')->assertSet('mode', 'week')
            ->set('date', 'not-a-date')->assertSet('date', now()->toDateString());

        $this->assertNotSame('#9ca3af', (new AppointmentCalendar)->colorFor($appointment));
    }

    public function test_calendar_creates_and_edits_appointments_with_conflict_rules(): void
    {
        $this->asManager();
        $start = $this->slot()->format('Y-m-d H:i');

        Livewire::test(AppointmentCalendar::class)
            ->call('openCreate', $start)
            ->assertActionMounted('createAppointment')
            ->assertActionDataSet(['assigned_to' => $this->manager->id])
            ->setActionData(['title' => 'Din calendar'])
            ->callMountedAction()->assertHasNoActionErrors();

        $appointment = Appointment::query()->where('title', 'Din calendar')->firstOrFail();
        $this->assertSame($this->slot()->format('Y-m-d H:i'), $appointment->starts_at->format('Y-m-d H:i'));

        // same slot again → blocked, nothing created
        Livewire::test(AppointmentCalendar::class)
            ->call('openCreate', $start)->setActionData(['title' => 'Dublură'])->callMountedAction()
            ->assertNotified('Suprapunere de programări');
        $this->assertDatabaseMissing('appointments', ['title' => 'Dublură']);

        Livewire::test(AppointmentCalendar::class)
            ->call('openEdit', $appointment->id)
            ->assertActionMounted('editAppointment')
            ->assertActionDataSet(['title' => 'Din calendar'])
            ->setActionData(['title' => 'Redenumit', 'status' => 'completed'])
            ->callMountedAction()->assertHasNoActionErrors();

        $this->assertSame('Redenumit', $appointment->refresh()->title);
        $this->assertSame(AppointmentStatus::Completed, $appointment->status);
    }

    public function test_calendar_is_read_only_or_forbidden_according_to_permissions(): void
    {
        $appointment = Appointment::factory()->create(['starts_at' => $this->slot(), 'status' => 'confirmed']);

        // b2b-agent has no appointments permission at all
        $this->actingAs($this->userWithRole('b2b-agent'));
        Livewire::test(AppointmentCalendar::class)->assertForbidden();

        // claims-consultant: view/create/update but not delete
        $viewer = $this->userWithRole('limited');
        $viewer->givePermissionTo('appointments.view');
        $this->actingAs($viewer);

        Livewire::test(AppointmentCalendar::class)->call('openCreate', $this->slot()->format('Y-m-d H:i'))->assertForbidden();
        Livewire::test(AppointmentCalendar::class)->call('openEdit', $appointment->id)
            ->setActionData(['title' => 'Hack'])->callMountedAction();
        $this->assertNotSame('Hack', $appointment->refresh()->title);
    }

    public function test_reminders_are_sent_once_and_only_when_due(): void
    {
        Notification::fake();
        $customer = Customer::factory()->create(['email' => 'client@example.test']);
        $due = Appointment::factory()->create(['customer_id' => $customer->id, 'assigned_to' => $this->manager->id,
            'starts_at' => now()->addHours(20), 'status' => 'confirmed', 'reminder_minutes_before' => 1440]);
        $later = Appointment::factory()->create(['customer_id' => $customer->id, 'starts_at' => now()->addDays(5), 'status' => 'confirmed', 'reminder_minutes_before' => 1440]);
        $disabled = Appointment::factory()->create(['customer_id' => $customer->id, 'starts_at' => now()->addHour(), 'status' => 'confirmed', 'reminder_minutes_before' => 0]);
        $cancelled = Appointment::factory()->create(['customer_id' => $customer->id, 'starts_at' => now()->addHour(), 'status' => 'cancelled', 'reminder_minutes_before' => 1440]);

        $this->artisan('crm:send-appointment-reminders')->assertSuccessful();

        Mail::assertQueued(AppointmentReminderMail::class, 1);
        Mail::assertQueued(AppointmentReminderMail::class, fn (AppointmentReminderMail $mail): bool => $mail->hasTo('client@example.test'));
        Notification::assertSentToTimes($this->manager, CrmAlertNotification::class, 1);
        $this->assertNotNull($due->refresh()->reminder_sent_at);
        $this->assertNotNull($due->customer_notified_at);
        $this->assertNull($later->refresh()->reminder_sent_at);
        $this->assertNull($disabled->refresh()->reminder_sent_at);
        $this->assertNull($cancelled->refresh()->reminder_sent_at);

        // idempotent: running again (cron overlap / retry) sends nothing more
        $this->artisan('crm:send-appointment-reminders')->assertSuccessful();
        $this->artisan('crm:send-appointment-reminders')->assertSuccessful();
        Mail::assertQueued(AppointmentReminderMail::class, 1);
        Notification::assertSentToTimes($this->manager, CrmAlertNotification::class, 1);
        $this->assertDatabaseHas('cron_runs', ['command' => 'crm:send-appointment-reminders']);
    }

    public function test_the_default_reminder_offset_comes_from_settings(): void
    {
        app(\App\Support\Settings::class)->set('crm.appointment_reminder_minutes', 120);
        $customer = Customer::factory()->create(['email' => 'client@example.test']);
        Appointment::factory()->create(['customer_id' => $customer->id, 'starts_at' => now()->addHours(5), 'status' => 'confirmed', 'reminder_minutes_before' => null]);

        $this->assertSame(0, app(AppointmentService::class)->sendDueReminders());
        $this->travel(4)->hours();
        $this->assertSame(1, app(AppointmentService::class)->sendDueReminders());
    }
}
