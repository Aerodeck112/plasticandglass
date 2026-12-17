<?php

namespace App\Models;

use App\Enums\QuoteStatus;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\HasAttachments;
use App\Support\Concerns\HasCommunications;
use App\Support\Concerns\HasNotes;
use App\Support\Money;
use App\Support\ReferenceNumber;
use App\Support\Tokens;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Quote / offer (ofertă). `number` (PG-O-YYYY-NNNNNN) is set automatically; `vat_rate` defaults to settings('company.vat_rate').
 * Amounts: subtotal = Σ line totals (after line discounts, VAT-exclusive); discount_total = global discount; total includes VAT.
 *
 * Table: `quotes`
 */
class Quote extends Model
{
    use Auditable, HasAttachments, HasCommunications, HasFactory, HasNotes;

    protected $hidden = ['public_token_hash'];

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
        'version' => 1,
        'currency' => 'RON',
        'subtotal' => 0,
        'discount_total' => 0,
        'vat_total' => 0,
        'total' => 0,
    ];

    protected $fillable = [
        'number',
        'lead_id',
        'customer_id',
        'vehicle_id',
        'claim_id',
        'status',
        'version',
        'title',
        'intro',
        'terms',
        'valid_until',
        'currency',
        'subtotal',
        'discount_total',
        'vat_rate',
        'vat_total',
        'total',
        'created_by',
        'sent_at',
        'viewed_at',
        'accepted_at',
        'accepted_ip',
        'accepted_name',
        'rejected_at',
        'reject_reason',
        'public_token_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => QuoteStatus::class,
            'version' => 'integer',
            'valid_until' => 'date',
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'vat_rate' => 'decimal:2',
            'vat_total' => 'decimal:2',
            'total' => 'decimal:2',
            'sent_at' => 'datetime',
            'viewed_at' => 'datetime',
            'accepted_at' => 'datetime',
            'rejected_at' => 'datetime',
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
     * @return BelongsTo<Claim, $this>
     */
    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<QuoteVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(QuoteVersion::class);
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
        static::creating(function (Quote $quote): void {
            $quote->number = $quote->number ?: ReferenceNumber::next('quote');
            $quote->created_by ??= auth()->id();

            if ($quote->vat_rate === null) {
                // Never hard-coded: the default VAT rate is a company setting.
                $rate = settings('company.vat_rate');
                $quote->vat_rate = is_numeric($rate) ? $rate : null;
            }
        });
    }

    /**
     * @return HasMany<QuoteItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(QuoteItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Recalculate subtotal / discount_total / vat_total / total from the items (see Money::totals()).
     * `discount_total` is the global discount amount and is capped at the subtotal.
     *
     * @return array<string, mixed> the full Money::totals() result
     */
    public function recalculate(bool $save = true): array
    {
        $totals = Money::totals($this->items()->get(), $this->discount_total, $this->vat_rate);

        $this->fill([
            'subtotal' => $totals['subtotal'],
            'discount_total' => $totals['discount_total'],
            'vat_total' => $totals['vat_total'],
            'total' => $totals['total'],
        ]);

        if ($save) {
            $this->save();
        }

        return $totals;
    }

    /**
     * Store an immutable snapshot of the current quote + items for the current `version`.
     */
    public function snapshot(?User $by = null): QuoteVersion
    {
        return $this->versions()->updateOrCreate(
            ['version' => $this->version],
            [
                'snapshot' => [
                    'quote' => collect($this->attributesToArray())->except(['public_token_hash'])->all(),
                    'items' => $this->items()->get()->map->attributesToArray()->all(),
                ],
                'created_by' => $by?->getKey() ?? auth()->id(),
            ],
        );
    }

    /**
     * Create (or rotate) the public access token. Returns the PLAIN token – only its sha256 hash is stored.
     */
    public function issuePublicToken(): string
    {
        $plain = Tokens::generate();

        $this->forceFill(['public_token_hash' => Tokens::hash($plain)])->save();

        return $plain;
    }

    public static function findByPublicToken(?string $plain): ?self
    {
        if (blank($plain)) {
            return null;
        }

        $quote = static::query()->where('public_token_hash', Tokens::hash($plain))->first();

        return $quote && Tokens::verify($plain, $quote->public_token_hash) ? $quote : null;
    }

    public function isExpired(): bool
    {
        return $this->status === QuoteStatus::Expired
            || ($this->valid_until !== null && $this->valid_until->endOfDay()->isPast() && in_array($this->status, [QuoteStatus::Sent, QuoteStatus::Viewed], true));
    }

    /**
     * Can the customer still accept / reject it?
     */
    public function isAwaitingAnswer(): bool
    {
        return in_array($this->status, [QuoteStatus::Sent, QuoteStatus::Viewed], true) && ! $this->isExpired();
    }

    public function scopeStatus(Builder $query, QuoteStatus $status): Builder
    {
        return $query->where('status', $status->value);
    }
}
