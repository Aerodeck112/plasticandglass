<?php

namespace App\Models;

use App\Enums\WorkOrderStatus;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\HasAttachments;
use App\Support\Concerns\HasCommunications;
use App\Support\Concerns\HasNotes;
use App\Support\Concerns\HasTasks;
use App\Support\ReferenceNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Work order (comandă de lucru). `number` (PG-W-YYYY-NNNNNN) is set automatically.
 *
 * Table: `work_orders`
 */
class WorkOrder extends Model
{
    use Auditable, HasAttachments, HasCommunications, HasFactory, HasNotes, HasTasks;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'open',
        'labor_cost' => 0,
        'materials_cost' => 0,
        'total_cost' => 0,
    ];

    protected $fillable = [
        'number',
        'quote_id',
        'lead_id',
        'claim_id',
        'customer_id',
        'vehicle_id',
        'title',
        'status',
        'assigned_to',
        'department_id',
        'started_at',
        'estimated_completion_at',
        'completed_at',
        'delivered_at',
        'mileage_in',
        'labor_cost',
        'materials_cost',
        'total_cost',
        'customer_visible_notes',
        'internal_notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => WorkOrderStatus::class,
            'started_at' => 'datetime',
            'estimated_completion_at' => 'datetime',
            'completed_at' => 'datetime',
            'delivered_at' => 'datetime',
            'mileage_in' => 'integer',
            'labor_cost' => 'decimal:2',
            'materials_cost' => 'decimal:2',
            'total_cost' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Quote, $this>
     */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    /**
     * @return BelongsTo<Lead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /**
     * @return BelongsTo<Claim, $this>
     */
    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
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
     * @return HasMany<WorkOrderStatusChange, $this>
     */
    public function statusChanges(): HasMany
    {
        return $this->hasMany(WorkOrderStatusChange::class);
    }

    /**
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    protected static function booted(): void
    {
        static::creating(function (WorkOrder $workOrder): void {
            $workOrder->number = $workOrder->number ?: ReferenceNumber::next('work_order');
        });
    }

    /**
     * @return HasMany<WorkOrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(WorkOrderItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Change the status, stamp the matching date column and record a WorkOrderStatusChange.
     * Returns null when the status did not change.
     */
    public function transitionTo(WorkOrderStatus $status, ?User $by = null, ?string $note = null): ?WorkOrderStatusChange
    {
        if ($this->status === $status) {
            return null;
        }

        return DB::transaction(function () use ($status, $by, $note): WorkOrderStatusChange {
            $from = $this->status;

            $this->status = $status;

            match ($status) {
                WorkOrderStatus::InProgress => $this->started_at ??= now(),
                WorkOrderStatus::Ready => $this->completed_at ??= now(),
                WorkOrderStatus::Delivered => $this->delivered_at ??= now(),
                default => null,
            };

            if ($status === WorkOrderStatus::Delivered) {
                $this->completed_at ??= now();
            }

            $this->save();

            return $this->statusChanges()->create([
                'from_status' => $from?->value,
                'to_status' => $status->value,
                'user_id' => $by?->getKey() ?? auth()->id(),
                'note' => $note,
            ]);
        });
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNotIn('status', [WorkOrderStatus::Delivered->value, WorkOrderStatus::Cancelled->value]);
    }

    public function scopeAssignedTo(Builder $query, User|int $user): Builder
    {
        return $query->where('assigned_to', $user instanceof User ? $user->getKey() : $user);
    }
}
