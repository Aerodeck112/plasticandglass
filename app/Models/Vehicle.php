<?php

namespace App\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\HasAttachments;
use App\Support\Concerns\HasNotes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Customer vehicle. `plate` and `vin` are stored normalised (upper-case, no spaces/dashes). Accessor: label.
 *
 * Table: `vehicles`
 */
class Vehicle extends Model
{
    use Auditable, HasAttachments, HasFactory, HasNotes, SoftDeletes;

    protected $fillable = [
        'customer_id',
        'make',
        'model',
        'year',
        'plate',
        'vin',
        'color',
        'fuel',
        'engine',
        'mileage',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'mileage' => 'integer',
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
     * @return HasMany<Lead, $this>
     */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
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

    public static function normalizePlate(?string $plate): ?string
    {
        $plate = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $plate));

        return $plate === '' ? null : $plate;
    }

    public static function normalizeVin(?string $vin): ?string
    {
        $vin = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $vin));

        return $vin === '' ? null : $vin;
    }

    public function setPlateAttribute(?string $value): void
    {
        $this->attributes['plate'] = self::normalizePlate($value);
    }

    public function setVinAttribute(?string $value): void
    {
        $this->attributes['vin'] = self::normalizeVin($value);
    }

    /**
     * e.g. "Dacia Logan 2020 (B123TST)".
     */
    public function getLabelAttribute(): string
    {
        $name = trim(implode(' ', array_filter([$this->make, $this->model, $this->year])));

        return trim($name.($this->plate ? " ({$this->plate})" : '')) ?: '#'.$this->getKey();
    }
}
