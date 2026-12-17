<?php

namespace App\Http\Controllers\Portal;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Services\Portal\PortalMessenger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AppointmentController extends PortalController
{
    public function index(Request $request): View
    {
        return view('portal.appointments', [
            'appointments' => Appointment::query()
                ->where('customer_id', $this->customer($request)->getKey())
                ->with(['vehicle', 'service'])
                ->orderByDesc('starts_at')->limit(50)->get(),
        ]);
    }

    /** A reschedule request is a message for the back office – the appointment itself is not changed. */
    public function reschedule(Request $request, int $appointment, PortalMessenger $messenger): RedirectResponse
    {
        $customer = $this->customer($request);
        $appointment = Appointment::query()->where('customer_id', $customer->getKey())->whereKey($appointment)->firstOrFail();

        abort_unless(in_array($appointment->status, [AppointmentStatus::Requested, AppointmentStatus::Confirmed], true) && $appointment->starts_at?->isFuture(), 403);

        $data = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'preferred_date' => ['nullable', 'date', 'after:today'],
        ], $this->messages(), ['message' => __('portal.appointments.message_label'), 'preferred_date' => __('portal.appointments.date_label')]);

        $body = __('portal.appointments.reschedule_body', [
            'date' => $appointment->starts_at->format('d.m.Y H:i'),
            'preferred' => filled($data['preferred_date'] ?? null) ? \Illuminate\Support\Carbon::parse($data['preferred_date'])->format('d.m.Y') : '—',
        ])."\n".$data['message'];

        $messenger->receiveFromCustomer(
            $customer, $body, $appointment,
            ['kind' => 'reschedule_request', 'appointment_id' => $appointment->getKey(), 'preferred_date' => $data['preferred_date'] ?? null],
            'appointment.requested',
            __('portal.staff.reschedule', ['date' => $appointment->starts_at->format('d.m.Y H:i')]),
        );

        return redirect()->route('portal.appointments.index')->with('portal.success', __('portal.appointments.reschedule_sent'));
    }
}
