<?php

namespace App\Models;

use App\Enums\GdprRequestStatus;
use App\Enums\GdprRequestType;
use App\Support\Concerns\Auditable;
use App\Support\ReferenceNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Data subject request. `reference` (PG-G-YYYY-NNNNNN) is set automatically; `due_at` defaults to 30 days after creation.
 *
 * Table: `gdpr_requests`
 */
class GdprRequest extends Model
{
    use Auditable, HasFactory;

    protected $hidden = ['verify_token_hash'];

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'new',
    ];

    protected $fillable = [
        'reference',
        'type',
        'requester_name',
        'email',
        'details',
        'status',
        'verify_token_hash',
        'verified_at',
        'customer_id',
        'handled_by',
        'completed_at',
        'resolution_notes',
        'due_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => GdprRequestType::class,
            'status' => GdprRequestStatus::class,
            'verified_at' => 'datetime',
            'completed_at' => 'datetime',
            'due_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    protected static function booted(): void
    {
        static::creating(function (GdprRequest $request): void {
            $request->reference = $request->reference ?: ReferenceNumber::next('gdpr');
            $request->due_at ??= now()->addDays(30);
        });
    }

    public function isOverdue(): bool
    {
        return $this->completed_at === null && $this->due_at !== null && $this->due_at->isPast();
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNotIn('status', [GdprRequestStatus::Completed->value, GdprRequestStatus::Rejected->value]);
    }
}
