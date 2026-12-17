<?php

namespace App\Http\Controllers\Crm\Api;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Services\Crm\AppointmentService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AppointmentController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $this->ability($request, 'appointments.view');

        $filters = $request->validate([
            'from' => ['nullable', 'date'], 'until' => ['nullable', 'date', 'after_or_equal:from'],
            'assigned_to' => ['nullable', 'integer'], 'status' => ['nullable', Rule::in(AppointmentStatus::values())],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = Appointment::query()
            ->when($filters['from'] ?? null, fn (Builder $q, $date) => $q->where('starts_at', '>=', CarbonImmutable::parse($date)->startOfDay()))
            ->when($filters['until'] ?? null, fn (Builder $q, $date) => $q->where('starts_at', '<=', CarbonImmutable::parse($date)->endOfDay()))
            ->when($filters['assigned_to'] ?? null, fn (Builder $q, $id) => $q->where('assigned_to', (int) $id))
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->orderBy('starts_at')->paginate($this->perPage($request))
            ->through(fn (Appointment $appointment): array => Transform::appointment($appointment));

        return response()->json($page);
    }

    /**
     * Creates an appointment. A conflict (same assignee / workshop resource) is never overridden through the
     * API: the request is refused with 409 and the conflicting appointments are listed.
     */
    public function store(Request $request, AppointmentService $service): JsonResponse
    {
        $this->ability($request, 'appointments.create');

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'all_day' => ['nullable', 'boolean'],
            'status' => ['nullable', Rule::in([AppointmentStatus::Requested->value, AppointmentStatus::Confirmed->value])],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'vehicle_id' => ['nullable', 'integer', 'exists:vehicles,id'],
            'lead_id' => ['nullable', 'integer', 'exists:leads,id'],
            'service_id' => ['nullable', 'integer', 'exists:services,id'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'resource_id' => ['nullable', 'integer', 'exists:resources,id'],
        ]);

        $start = CarbonImmutable::parse($data['starts_at']);
        $end = isset($data['ends_at']) ? CarbonImmutable::parse($data['ends_at']) : $start->addMinutes(AppointmentService::defaultDurationMinutes());

        $conflicts = $service->conflicts($start, $end, $data['assigned_to'] ?? null, $data['resource_id'] ?? null);

        if ($conflicts->isNotEmpty()) {
            return response()->json([
                'message' => __('crm.api.appointment_conflict'),
                'conflicts' => $conflicts->map(fn (Appointment $a): array => Transform::appointment($a))->values()->all(),
            ], 409);
        }

        $appointment = Appointment::query()->create(array_filter($data, fn ($v) => $v !== null) + [
            'starts_at' => $start, 'ends_at' => $end,
            'status' => $data['status'] ?? AppointmentStatus::Requested->value,
            'created_by' => $request->user()->getKey(),
        ]);

        return response()->json(['data' => Transform::appointment($appointment->refresh())], 201);
    }
}
