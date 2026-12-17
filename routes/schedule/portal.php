<?php

use Illuminate\Support\Facades\Schedule;

// Client portal: expired / revoked access tokens are removed after 30 days.
Schedule::command('portal:purge-tokens')->dailyAt('03:40')->withoutOverlapping();
