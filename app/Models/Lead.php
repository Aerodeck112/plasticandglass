<?php

namespace App\Models;

use App\Enums\LeadType;
use App\Enums\Priority;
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
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * Sales lead / incoming request. `reference` (PG-L-YYYY-NNNNNN) and the default pipeline stage are set automatically on create.
 * Contact snapshot columns (contact_*) allow a lead to exist before a customer record.
 *
 * Table: `leads`
 */
class Lead extends Model
{
    use Auditable, HasAttachments, HasCommunications, HasFactory, HasNotes, HasTasks, SoftDeletes;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'type' => 'other',
        'priority' => 'normal',
        'via_insurance' => false,
    ];

    protected $fillable = [
        'reference',
        'customer_id',
        'vehicle_id',
        'service_id',
        'pipeline_stage_id',
        'type',
        'title',
        'description',
        'source',
        'source_detail',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_term',
        'utm_content',
        'referrer',
        'landing_page',
        'assigned_to',
        'priority',
        'estimated_value',
        'via_insurance',
        'due_at',
        'contacted_at',
        'closed_at',
        'lost_reason',
        'contact_name',
        'contact_email',
        'contact_phone',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => LeadType::class,
            'priority' => Priority::class,
            'estimated_value' => 'decimal:2',
            'via_insurance' => 'boolean',
            'due_at' => 'datetime',
            'contacted_at' => 'datetime',
            'closed_at' => 'datetime',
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
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @return BelongsTo<PipelineStage, $this>
     */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class, 'pipeline_stage_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @return HasMany<LeadStageChange, $this>
     */
    public function stageChanges(): HasMany
    {
        return $this->hasMany(LeadStageChange::class);
    }

    /**
     * @return HasMany<Quote, $this>
     */
    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    /**
     * @return HasMany<Claim, $this>
     */
    public function claims(): HasMany
    {
        return $this->hasMany(Claim::class);
    }

    /**
     * @return HasMany<WorkOrder, $this>
     */
    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    /**
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * @return HasMany<FormSubmission, $this>
     */
    public function formSubmissions(): HasMany
    {
        return $this->hasMany(FormSubmission::class);
    }

    protected static function booted(): void
    {
        static::creating(function (Lead $lead): void {
            $lead->reference = $lead->reference ?: ReferenceNumber::next('lead');
            $lead->pipeline_stage_id ??= PipelineStage::defaultStage()?->getKey();
        });
    }

    /**
     * Move the lead to another pipeline stage and record a LeadStageChange.
     * Sets/clears `closed_at` for won/lost stages. Returns null when the stage did not change.
     */
    public function moveToStage(PipelineStage|int $stage, ?User $by = null): ?LeadStageChange
    {
        $stage = $stage instanceof PipelineStage ? $stage : PipelineStage::query()->findOrFail($stage);

        if ((int) $this->pipeline_stage_id === (int) $stage->getKey()) {
            return null;
        }

        return DB::transaction(function () use ($stage, $by): LeadStageChange {
            $from = $this->pipeline_stage_id;

            $this->pipeline_stage_id = $stage->getKey();
            $this->closed_at = $stage->isClosing() ? ($this->closed_at ?? now()) : null;
            $this->save();
            $this->setRelation('stage', $stage);

            return $this->stageChanges()->create([
                'from_stage_id' => $from,
                'to_stage_id' => $stage->getKey(),
                'user_id' => $by?->getKey() ?? auth()->id(),
            ]);
        });
    }

    /**
     * Name to show for the lead's contact: customer display name or the snapshot.
     */
    public function getContactDisplayNameAttribute(): ?string
    {
        return $this->customer?->display_name ?: $this->contact_name;
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('closed_at');
    }

    public function scopeWon(Builder $query): Builder
    {
        return $query->whereHas('stage', fn (Builder $q) => $q->where('is_won', true));
    }

    public function scopeLost(Builder $query): Builder
    {
        return $query->whereHas('stage', fn (Builder $q) => $q->where('is_lost', true));
    }

    public function scopeAssignedTo(Builder $query, User|int $user): Builder
    {
        return $query->where('assigned_to', $user instanceof User ? $user->getKey() : $user);
    }

    public function scopeUnassigned(Builder $query): Builder
    {
        return $query->whereNull('assigned_to');
    }
}
