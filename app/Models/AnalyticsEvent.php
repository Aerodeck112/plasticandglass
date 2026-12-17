<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * First-party, cookieless analytics event. `meta` must NEVER contain PII (names, e-mails, phones, plates, VIN).
 *
 * Table: `analytics_events`
 */
class AnalyticsEvent extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'name',
        'session_hash',
        'path',
        'source',
        'medium',
        'campaign',
        'meta',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'meta' => 'array',
        ];
    }
}
