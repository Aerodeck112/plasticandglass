<?php

namespace App\Models;

use App\Enums\EmailListType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * E-mail list.
 *
 * Table: `email_lists`
 */
class EmailList extends Model
{
    use HasFactory;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'type' => 'custom',
    ];

    protected $fillable = [
        'name',
        'description',
        'type',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => EmailListType::class,
        ];
    }

    /**
     * @return HasMany<EmailCampaign, $this>
     */
    public function campaigns(): HasMany
    {
        return $this->hasMany(EmailCampaign::class, 'list_id');
    }

    /**
     * @return BelongsToMany<EmailContact, $this>
     */
    public function contacts(): BelongsToMany
    {
        return $this->belongsToMany(EmailContact::class, 'email_contact_list', 'email_list_id', 'email_contact_id')->withTimestamps();
    }
}
