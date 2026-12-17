<?php

namespace App\Models;

use App\Enums\CustomerType;
use App\Enums\PreferredContact;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\HasAttachments;
use App\Support\Concerns\HasCommunications;
use App\Support\Concerns\HasNotes;
use App\Support\Concerns\HasTasks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Customer (natural person or company). Accessor: display_name. GDPR erasure sets `anonymized_at`.
 *
 * Table: `customers`
 */
class Customer extends Model
{
    use Auditable, HasAttachments, HasCommunications, HasFactory, HasNotes, HasTasks, SoftDeletes;

    protected $appends = ['display_name'];

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'type' => 'person',
        'marketing_consent' => false,
        'is_active' => true,
    ];

    protected $fillable = [
        'type',
        'first_name',
        'last_name',
        'company_name',
        'cui',
        'reg_com',
        'email',
        'phone',
        'phone_alt',
        'address',
        'city',
        'county',
        'postal_code',
        'preferred_contact',
        'marketing_consent',
        'marketing_consent_at',
        'source',
        'notes',
        'assigned_to',
        'is_active',
        'anonymized_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CustomerType::class,
            'preferred_contact' => PreferredContact::class,
            'marketing_consent' => 'boolean',
            'marketing_consent_at' => 'datetime',
            'is_active' => 'boolean',
            'anonymized_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @return HasMany<Vehicle, $this>
     */
    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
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

    /**
     * @return HasMany<PortalToken, $this>
     */
    public function portalTokens(): HasMany
    {
        return $this->hasMany(PortalToken::class);
    }

    /**
     * @return HasMany<FormSubmission, $this>
     */
    public function formSubmissions(): HasMany
    {
        return $this->hasMany(FormSubmission::class);
    }

    /**
     * @return HasMany<Communication, $this>
     */
    public function customerCommunications(): HasMany
    {
        return $this->hasMany(Communication::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * "Company SRL" for companies, "First Last" for persons, with graceful fallbacks.
     */
    public function getDisplayNameAttribute(): string
    {
        $person = trim(($this->first_name ?? '').' '.($this->last_name ?? ''));
        $company = trim((string) $this->company_name);

        $name = $this->type === CustomerType::Company
            ? ($company ?: $person)
            : ($person ?: $company);

        return $name ?: ($this->email ?: ($this->phone ?: '#'.$this->getKey()));
    }

    public function getFullNameAttribute(): string
    {
        return trim(($this->first_name ?? '').' '.($this->last_name ?? ''));
    }

    public function isCompany(): bool
    {
        return $this->type === CustomerType::Company;
    }

    public function isAnonymized(): bool
    {
        return $this->anonymized_at !== null;
    }

    public function scopeCompanies(Builder $query): Builder
    {
        return $query->where('type', CustomerType::Company->value);
    }

    public function scopePersons(Builder $query): Builder
    {
        return $query->where('type', CustomerType::Person->value);
    }

    /**
     * Find an existing customer by e-mail or phone (used by lead intake to avoid duplicates).
     */
    public static function findByContact(?string $email, ?string $phone): ?self
    {
        $email = $email ? mb_strtolower(trim($email)) : null;
        $phone = $phone ? trim($phone) : null;

        if (! $email && ! $phone) {
            return null;
        }

        return static::query()
            ->whereNull('anonymized_at')
            ->where(function (Builder $q) use ($email, $phone): void {
                if ($email) {
                    $q->orWhere('email', $email);
                }
                if ($phone) {
                    $q->orWhere('phone', $phone)->orWhere('phone_alt', $phone);
                }
            })
            ->orderBy('id')
            ->first();
    }

    public function setEmailAttribute(?string $value): void
    {
        $this->attributes['email'] = filled($value) ? mb_strtolower(trim($value)) : null;
    }
}
