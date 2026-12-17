<?php

use App\Platform\Cron\CronRecorder;
use Illuminate\Support\Facades\Schedule;

// Platform module scheduled tasks.

// Proof that cron works: one heartbeat row per scheduler tick (shown in "Stare sistem").
Schedule::call(fn () => app(CronRecorder::class)->heartbeat('cli'))
    ->everyMinute()->name(CronRecorder::HEARTBEAT)->description(CronRecorder::HEARTBEAT);

// Shared hosting has no queue daemon: drain the database queue from cron, bounded to < 1 minute.
Schedule::command('queue:work --stop-when-empty --max-time='.(int) config('platform.queue.max_time', 50).' --tries=3 --sleep=0')
    ->everyMinute()->withoutOverlapping(5);

// Automatic backup: starts when due and continues in time-boxed slices until finished.
Schedule::command('platform:backup:tick')->everyMinute()->withoutOverlapping(10);

Schedule::command('platform:cron:prune')->dailyAt('04:40');
