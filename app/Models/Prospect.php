<?php

namespace App\Models;

use App\Enums\ContactEligibility;
use App\Enums\ProspectStatus;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\HasCommunications;
use App\Support\Concerns\HasNotes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * B2B prospect (company). Only public company data; proposals are drafts until an admin approves them.
 * `dedupe_hash` is filled automatically (CUI → domain → name+locality).
 *
 * Table: `prospects`
 */
class Prospect extends Model
{
    use Auditable, HasCommunications, HasFactory, HasNotes;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'score' => 0,
        'status' => 'new',
        'contact_eligibility' => 'unknown',
    ];

    protected $fillable = [
        'company_name',
        'legal_name',
        'cui',
        'website',
        'domain',
        'industry',
        'industry_category',
        'locality',
        'county',
        'address',
        'general_email',
        'phone',
        'source_key',
        'source_url',
        'data_verified_at',
        'score',
        'score_breakdown',
        'relevant_services',
        'evidence',
        'opportunity_reason',
        'proposal_subject',
        'proposal_draft',
        'status',
        'contact_eligibility',
        'reviewed_by',
        'reviewed_at',
        'customer_id',
        'dedupe_hash',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data_verified_at' => 'datetime',
            'score' => 'integer',
            'score_breakdown' => 'array',
            'relevant_services' => 'array',
            'evidence' => 'array',
            'status' => ProspectStatus::class,
            'contact_eligibility' => ContactEligibility::class,
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    protected static function booted(): void
    {
        static::creating(function (Prospect $prospect): void {
            $prospect->domain = $prospect->domain ?: self::domainFromUrl($prospect->website);
            $prospect->dedupe_hash = $prospect->dedupe_hash ?: self::makeDedupeHash($prospect->cui, $prospect->domain, $prospect->company_name, $prospect->locality);
        });
    }

    /**
     * Stable de-duplication hash: CUI if known, else website domain, else normalised name + locality.
     */
    public static function makeDedupeHash(?string $cui, ?string $domain, ?string $companyName, ?string $locality = null): string
    {
        $cui = preg_replace('/\D/', '', (string) $cui);

        $basis = match (true) {
            $cui !== '' && $cui !== null => 'cui:'.$cui,
            filled($domain) => 'domain:'.mb_strtolower(trim((string) $domain)),
            default => 'name:'.Str::slug((string) $companyName).'|'.Str::slug((string) $locality),
        };

        return hash('sha256', $basis);
    }

    public static function domainFromUrl(?string $url): ?string
    {
        if (blank($url)) {
            return null;
        }

        $host = parse_url(str_contains($url, '://') ? $url : 'https://'.$url, PHP_URL_HOST);

        return $host ? preg_replace('/^www\./', '', mb_strtolower($host)) : null;
    }

    /**
     * May a commercial e-mail be sent? (approved by an admin + legally eligible + not blocked)
     */
    public function isContactable(): bool
    {
        return $this->status === ProspectStatus::Approved
            && $this->contact_eligibility === ContactEligibility::EligibleB2bGeneric
            && filled($this->general_email);
    }

    public function scopeStatus(Builder $query, ProspectStatus $status): Builder
    {
        return $query->where('status', $status->value);
    }
}
