<?php

namespace App\Models;

use App\Enums\ClaimStatus;
use App\Enums\InsuranceType;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\HasAttachments;
use App\Support\Concerns\HasCommunications;
use App\Support\Concerns\HasNotes;
use App\Support\Concerns\HasTasks;
use App\Support\ReferenceNumber;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Insurance claim file (dosar de daună). `number` (PG-D-YYYY-NNNNNN) is set automatically.
 * Documents are Attachments whose `category` equals a claim_document_types.key.
 *
 * Table: `claims`
 */
class Claim extends Model
{
    use Auditable, HasAttachments, HasCommunications, HasFactory, HasNotes, HasTasks, SoftDeletes;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'insurance_type' => 'other',
        'status' => 'new',
    ];

    protected $fillable = [
        'number',
        'lead_id',
        'customer_id',
        'vehicle_id',
        'insurance_type',
        'insurer_id',
        'insurer_name',
        'insurer_claim_number',
        'policy_number',
        'event_date',
        'event_description',
        'guilty_party_details',
        'status',
        'assigned_to',
        'deadline_at',
        'estimated_value',
        'approved_value',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'insurance_type' => InsuranceType::class,
            'event_date' => 'date',
            'status' => ClaimStatus::class,
            'deadline_at' => 'datetime',
            'estimated_value' => 'decimal:2',
            'approved_value' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Lead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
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
     * @return BelongsTo<Insurer, $this>
     */
    public function insurer(): BelongsTo
    {
        return $this->belongsTo(Insurer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @return HasMany<ClaimStatusChange, $this>
     */
    public function statusChanges(): HasMany
    {
        return $this->hasMany(ClaimStatusChange::class);
    }

    /**
     * @return HasMany<Quote, $this>
     */
    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    /**
     * @return HasMany<WorkOrder, $this>
     */
    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    protected static function booted(): void
    {
        static::creating(function (Claim $claim): void {
            $claim->number = $claim->number ?: ReferenceNumber::next('claim');
        });
    }

    /**
     * Change the status and record a ClaimStatusChange. Returns null when the status did not change.
     */
    public function transitionTo(ClaimStatus $status, ?User $by = null, ?string $note = null): ?ClaimStatusChange
    {
        if ($this->status === $status) {
            return null;
        }

        return DB::transaction(function () use ($status, $by, $note): ClaimStatusChange {
            $from = $this->status;

            $this->status = $status;
            $this->save();

            return $this->statusChanges()->create([
                'from_status' => $from?->value,
                'to_status' => $status->value,
                'user_id' => $by?->getKey() ?? auth()->id(),
                'note' => $note,
            ]);
        });
    }

    /**
     * Insurer name: managed insurer record or the free-text fallback.
     */
    public function getInsurerDisplayNameAttribute(): ?string
    {
        return $this->insurer?->name ?: $this->insurer_name;
    }

    /**
     * Active document types that are mandatory for this claim's insurance type.
     *
     * @return Collection<int, ClaimDocumentType>
     */
    public function requiredDocumentTypes(): Collection
    {
        return ClaimDocumentType::query()->active()->ordered()->get()
            ->filter(fn (ClaimDocumentType $type): bool => $type->isRequiredFor($this->insurance_type))
            ->values()
            ->toBase();
    }

    /**
     * Mandatory document types for which no attachment (category = type key) has been uploaded yet.
     *
     * @return Collection<int, ClaimDocumentType>
     */
    public function missingRequiredDocuments(): Collection
    {
        $present = $this->attachments()->pluck('category')->unique()->all();

        return $this->requiredDocumentTypes()
            ->reject(fn (ClaimDocumentType $type): bool => in_array($type->key, $present, true))
            ->values();
    }

    public function hasAllRequiredDocuments(): bool
    {
        return $this->missingRequiredDocuments()->isEmpty();
    }

    /**
     * Claims that may describe the same event:
     *  - same insurer claim number, OR
     *  - same vehicle (VIN or plate, normalised) – and, when an event date is given, the same event date.
     * Returns an empty collection when no criterion is supplied.
     *
     * @return EloquentCollection<int, Claim>
     */
    public static function findPossibleDuplicates(?string $vin = null, ?string $plate = null, ?string $insurerClaimNumber = null, DateTimeInterface|string|null $eventDate = null, ?int $exceptId = null): EloquentCollection
    {
        $vin = Vehicle::normalizeVin($vin);
        $plate = Vehicle::normalizePlate($plate);
        $insurerClaimNumber = filled($insurerClaimNumber) ? trim((string) $insurerClaimNumber) : null;
        $eventDate = filled($eventDate) ? Carbon::parse($eventDate)->toDateString() : null;

        if (! $vin && ! $plate && ! $insurerClaimNumber) {
            return (new static)->newCollection();
        }

        return static::query()
            ->when($exceptId, fn (Builder $q) => $q->whereKeyNot($exceptId))
            ->where(function (Builder $q) use ($vin, $plate, $insurerClaimNumber, $eventDate): void {
                if ($insurerClaimNumber) {
                    $q->orWhere('insurer_claim_number', $insurerClaimNumber);
                }

                if ($vin || $plate) {
                    $q->orWhere(function (Builder $q) use ($vin, $plate, $eventDate): void {
                        $q->whereHas('vehicle', function (Builder $q) use ($vin, $plate): void {
                            $q->where(function (Builder $q) use ($vin, $plate): void {
                                if ($vin) {
                                    $q->orWhere('vin', $vin);
                                }
                                if ($plate) {
                                    $q->orWhere('plate', $plate);
                                }
                            });
                        });

                        if ($eventDate) {
                            $q->whereDate('event_date', $eventDate);
                        }
                    });
                }
            })
            ->with(['vehicle', 'customer'])
            ->orderByDesc('id')
            ->get();
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNotIn('status', [ClaimStatus::Completed->value, ClaimStatus::Closed->value, ClaimStatus::Rejected->value]);
    }

    public function scopeAssignedTo(Builder $query, User|int $user): Builder
    {
        return $query->where('assigned_to', $user instanceof User ? $user->getKey() : $user);
    }
}
