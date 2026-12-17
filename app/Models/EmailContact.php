<?php

namespace App\Models;

use App\Enums\ConsentBasis;
use App\Enums\EmailContactStatus;
use App\Support\Tokens;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * E-mail marketing contact. `unsubscribe_token` is generated automatically; e-mail is stored lower-case.
 * Marketing may only be sent when isMailable() is true.
 *
 * Table: `email_contacts`
 */
class EmailContact extends Model
{
    use HasFactory;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
        'consent_basis' => 'none',
        'bounce_count' => 0,
    ];

    protected $fillable = [
        'email',
        'name',
        'company',
        'locality',
        'customer_id',
        'prospect_id',
        'status',
        'consent_basis',
        'consent_at',
        'consent_source',
        'tags',
        'unsubscribe_token',
        'unsubscribed_at',
        'bounce_count',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => EmailContactStatus::class,
            'consent_basis' => ConsentBasis::class,
            'consent_at' => 'datetime',
            'tags' => 'array',
            'unsubscribed_at' => 'datetime',
            'bounce_count' => 'integer',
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
     * @return BelongsTo<Prospect, $this>
     */
    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }

    /**
     * @return HasMany<EmailSend, $this>
     */
    public function sends(): HasMany
    {
        return $this->hasMany(EmailSend::class, 'contact_id');
    }

    protected static function booted(): void
    {
        static::creating(function (EmailContact $contact): void {
            $contact->unsubscribe_token = $contact->unsubscribe_token ?: Tokens::generate();
        });
    }

    /**
     * @return BelongsToMany<EmailList, $this>
     */
    public function lists(): BelongsToMany
    {
        return $this->belongsToMany(EmailList::class, 'email_contact_list', 'email_contact_id', 'email_list_id')->withTimestamps();
    }

    public function setEmailAttribute(?string $value): void
    {
        $this->attributes['email'] = mb_strtolower(trim((string) $value));
    }

    /**
     * Subscribed, with a legal basis, and not on the suppression list.
     */
    public function isMailable(): bool
    {
        return $this->status === EmailContactStatus::Subscribed
            && $this->consent_basis !== ConsentBasis::None
            && ! EmailSuppression::isSuppressed($this->email);
    }

    public function unsubscribe(): void
    {
        $this->forceFill(['status' => EmailContactStatus::Unsubscribed, 'unsubscribed_at' => now()])->save();
    }

    public function scopeSubscribed(Builder $query): Builder
    {
        return $query->where('status', EmailContactStatus::Subscribed->value);
    }

    /**
     * Subscribed + legal basis + not suppressed (query equivalent of isMailable()).
     */
    public function scopeMailable(Builder $query): Builder
    {
        return $query->where('status', EmailContactStatus::Subscribed->value)
            ->where('consent_basis', '!=', ConsentBasis::None->value)
            ->whereNotIn('email', EmailSuppression::query()->select('email'));
    }
}
