<?php

use Illuminate\Support\Facades\Schedule;

// Growth module (B2B prospecting + e-mail marketing) scheduled tasks.

// B2B prospecting "every 48 hours": a cron expression like `0 3 */2 * *` is not a true 48 h cadence across month
// ends, so the command is evaluated hourly at night and starts only when prospecting is enabled and the last
// successful run finished ≥ 47 h ago (App\Services\Prospecting\CadenceChecker). It also resumes interrupted runs.
Schedule::command('b2b:prospect-run --if-due')
    ->hourly()
    ->between('01:00', '05:59')
    ->withoutOverlapping(30)
    ->name('growth-b2b-prospect-run');

// E-mail campaigns: start due scheduled campaigns and queue one throttled batch per sending campaign.
Schedule::command('email:campaigns-dispatch')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->name('growth-email-campaigns-dispatch');

// Optional IMAP bounce mailbox (no-op without ext-imap / configuration).
Schedule::command('email:bounces-check')
    ->hourly()
    ->withoutOverlapping(10)
    ->name('growth-email-bounces-check');
