<?php

namespace App\Services\Crm;

use App\Enums\AppointmentStatus;
use App\Mail\Crm\AppointmentReminderMail;
use App\Models\Appointment;
use App\Notifications\Crm\CrmAlertNotification;
use App\Services\Crm\Support\CrmMail;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

class AppointmentService
{
    public static function defaultDurationMinutes(): int
    {
        return max(5, (int) settings('crm.appointment_default_minutes', 60));
    }

    public static function defaultReminderMinutes(): int
    {
        return max(0, (int) settings('crm.appointment_reminder_minutes', 1440));
    }

    /**
     * Active appointments overlapping the interval for the same workshop resource or the same assignee.
     *
     * @return Collection<int, Appointment>
     */
    public function conflicts(CarbonInterface|string $startsAt, CarbonInterface|string|null $endsAt, ?int $assignedTo, ?int $resourceId, ?int $exceptId = null): Collection
    {
        if (! $assignedTo && ! $resourceId) {
            return new Collection;
        }

        $start = Carbon::parse($startsAt);
        $end = $endsAt ? Carbon::parse($endsAt) : $start->copy()->addMinutes(self::defaultDurationMinutes());
        $default = self::defaultDurationMinutes();

        return Appointment::query()
            ->with(['assignee', 'resource', 'customer'])
            ->when($exceptId, fn (Builder $q) => $q->whereKeyNot($exceptId))
            ->whereNotIn('status', [AppointmentStatus::Cancelled->value, AppointmentStatus::NoShow->value])
            ->where(function (Builder $q) use ($assignedTo, $resourceId): void {
                if ($assignedTo) {
                    $q->orWhere('assigned_to', $assignedTo);
                }
                if ($resourceId) {
                    $q->orWhere('resource_id', $resourceId);
                }
            })
            ->where('starts_at', '<', $end)
            // Coarse SQL window (portable); the exact overlap is decided below with the default duration for open-ended rows.
            ->where('starts_at', '>', $start->copy()->subDays(2))
            ->orderBy('starts_at')
            ->get()
            ->filter(function (Appointment $other) use ($start, $default): bool {
                $otherEnd = $other->ends_at ?: $other->starts_at->copy()->addMinutes($default);

                return $otherEnd->greaterThan($start);
            })
            ->values();
    }

    /**
     * Sends due reminders (customer e-mail when an address exists + database notification to the assignee).
     * Idempotent: each appointment is claimed atomically through `reminder_sent_at`.
     *
     * @return int number of reminders sent
     */
    public function sendDueReminders(): int
    {
        $sent = 0;
        $default = self::defaultReminderMinutes();

        $candidates = Appointment::query()
            ->with(['customer', 'assignee', 'vehicle', 'service'])
            ->whereNull('reminder_sent_at')
            ->whereIn('status', [AppointmentStatus::Requested->value, AppointmentStatus::Confirmed->value])
            ->where('starts_at', '>', now())
            ->where('starts_at', '<=', now()->addDays(14))
            ->orderBy('starts_at')
            ->limit(500)
            ->get();

        foreach ($candidates as $appointment) {
            $minutes = $appointment->reminder_minutes_before ?? $default;

            if ($minutes <= 0 || $appointment->starts_at->copy()->subMinutes($minutes)->isFuture()) {
                continue;
            }

            $claimed = Appointment::query()->whereKey($appointment->getKey())->whereNull('reminder_sent_at')
                ->update(['reminder_sent_at' => now()]);

            if ($claimed !== 1) {
                continue;
            }

            $email = $appointment->customer?->email;
            if (filled($email)) {
                CrmMail::mailer()->to($email)->queue(new AppointmentReminderMail($appointment));
                Appointment::query()->whereKey($appointment->getKey())->update(['customer_notified_at' => now()]);
            }

            $appointment->assignee?->notify(new CrmAlertNotification(
                title: __('crm.notifications.appointment_reminder_title', ['time' => $appointment->starts_at->format('d.m.Y H:i')]),
                body: $appointment->title,
                url: \App\Filament\Resources\Crm\Appointments\AppointmentResource::getUrl('edit', ['record' => $appointment], panel: 'admin'),
                icon: 'heroicon-o-clock',
                color: 'warning',
                kind: 'appointment_reminder',
            ));

            $sent++;
        }

        return $sent;
    }
}
