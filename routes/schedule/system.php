<?php

use Illuminate\Support\Facades\Schedule;

// System / GDPR module scheduled tasks.

// Data retention (deletes only when gdpr.retention_enabled is on; always removes expired GDPR export archives
// through the same command when enabled). Runs at night, never overlapping.
Schedule::command('gdpr:apply-retention')->dailyAt('03:20')->withoutOverlapping();

// Personal-data export archives are deleted 7 days after creation regardless of the retention switch.
Schedule::command('gdpr:purge-exports')->dailyAt('03:10')->withoutOverlapping();
