<?php

namespace App\Models;

use App\Enums\RunStatus;
use App\Enums\RunTrigger;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Log of one prospecting run (cron or manual).
 *
 * Table: `prospecting_runs`
 */
class ProspectingRun extends Model
{
    use HasFactory;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'trigger' => 'manual',
        'status' => 'running',
    ];

    protected $fillable = [
        'trigger',
        'status',
        'started_at',
        'finished_at',
        'stats',
        'cost_estimate',
        'log',
        'error',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trigger' => RunTrigger::class,
            'status' => RunStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'stats' => 'array',
            'cost_estimate' => 'decimal:4',
        ];
    }
}
