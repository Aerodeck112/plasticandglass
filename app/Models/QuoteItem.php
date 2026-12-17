<?php

namespace App\Models;

use App\Enums\LineItemType;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Quote line. `line_total` (VAT-exclusive, after line discount) is recomputed on every save. A null `vat_rate` inherits the quote rate.
 *
 * Table: `quote_items`
 */
class QuoteItem extends Model
{
    use HasFactory;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'type' => 'service',
        'quantity' => 1,
        'unit_price' => 0,
        'discount_percent' => 0,
        'line_total' => 0,
        'sort_order' => 0,
    ];

    protected $fillable = [
        'quote_id',
        'type',
        'service_id',
        'description',
        'quantity',
        'unit',
        'unit_price',
        'discount_percent',
        'vat_rate',
        'line_total',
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
            'unit_price' => 'decimal:2',
            'discount_percent' => 'decimal:2',
            'vat_rate' => 'decimal:2',
            'line_total' => 'decimal:2',
            'sort_order' => 'integer',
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
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    protected static function booted(): void
    {
        static::saving(function (QuoteItem $item): void {
            $item->line_total = Money::lineTotal($item->quantity, $item->unit_price, $item->discount_percent);
        });
    }
}
