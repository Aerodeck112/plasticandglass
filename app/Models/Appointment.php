<?php

namespace App\Models;

use App\Enums\AppointmentStatus;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\HasNotes;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Calendar appointment (customer visit / workshop slot).
 *
 * Table: `appointments`
 */
class Appointment extends Model
{
    use Auditable, HasFactory, HasNotes;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'all_day' => false,
        'status' => 'requested',
    ];

    protected $fillable = [
        'customer_id',
        'vehicle_id',
        'lead_id',
        'work_order_id',
        'service_id',
        'title',
        'description',
        'starts_at',
        'ends_at',
        'all_day',
        'status',
        'assigned_to',
        'department_id',
        'resource_id',
        'reminder_minutes_before',
        'reminder_sent_at',
        'customer_notified_at',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'all_day' => 'boolean',
            'status' => AppointmentStatus::class,
            'reminder_minutes_before' => 'integer',
            'reminder_sent_at' => 'datetime',
            'customer_notified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /**
     * @return BelongsTo<Lead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /**
     * @return BelongsTo<WorkOrder, $this>
     */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<WorkshopResource, $this>
     */
    public function resource(): BelongsTo
    {
        return $this->belongsTo(WorkshopResource::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Appointments overlapping the [$from, $to] interval.
     */
    public function scopeBetween(Builder $query, DateTimeInterface|string $from, DateTimeInterface|string $to): Builder
    {
        return $query->where('starts_at', '<=', $to)
            ->where(fn (Builder $q) => $q->where('ends_at', '>=', $from)->orWhere(fn (Builder $q) => $q->whereNull('ends_at')->where('starts_at', '>=', $from)));
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->where('starts_at', '>=', now())
            ->whereNotIn('status', [AppointmentStatus::Cancelled->value, AppointmentStatus::NoShow->value, AppointmentStatus::Completed->value])
            ->orderBy('starts_at');
    }

    public function scopeAssignedTo(Builder $query, User|int $user): Builder
    {
        return $query->where('assigned_to', $user instanceof User ? $user->getKey() : $user);
    }
}
