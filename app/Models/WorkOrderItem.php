<?php

namespace App\Models;

use App\Enums\LineItemType;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Work order line / checklist item. Accessors: line_cost (quantity × unit_cost), line_price (quantity × unit_price).
 *
 * Table: `work_order_items`
 */
class WorkOrderItem extends Model
{
    use HasFactory;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'type' => 'labor',
        'quantity' => 1,
        'unit_cost' => 0,
        'unit_price' => 0,
        'is_done' => false,
        'sort_order' => 0,
    ];

    protected $fillable = [
        'work_order_id',
        'type',
        'description',
        'quantity',
        'unit',
        'unit_cost',
        'unit_price',
        'is_done',
        'done_by',
        'done_at',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => LineItemType::class,
            'quantity' => 'decimal:2',
            'unit_cost' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'is_done' => 'boolean',
            'done_at' => 'datetime',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<WorkOrder, $this>
     */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function getLineCostAttribute(): string
    {
        return Money::multiply($this->unit_cost, $this->quantity);
    }

    public function getLinePriceAttribute(): string
    {
        return Money::multiply($this->unit_price, $this->quantity);
    }

    public function markDone(?User $by = null): void
    {
        $this->forceFill(['is_done' => true, 'done_by' => $by?->getKey() ?? auth()->id(), 'done_at' => now()])->save();
    }
}
