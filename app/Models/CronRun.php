<?php

namespace App\Models;

use App\Enums\CronRunStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Execution log of a scheduled command (health view for shared-hosting cron).
 *
 * Table: `cron_runs`
 */
class CronRun extends Model
{
    use HasFactory;

    public $timestamps = false;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'running',
    ];

    protected $fillable = [
        'command',
        'status',
        'started_at',
        'finished_at',
        'duration_ms',
        'output',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CronRunStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'duration_ms' => 'integer',
        ];
    }
}
