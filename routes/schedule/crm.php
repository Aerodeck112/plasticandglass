<?php

use Illuminate\Support\Facades\Schedule;

// CRM scheduled tasks (driven by the single cPanel cron entry → schedule:run).
Schedule::command('crm:send-appointment-reminders')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('crm:expire-quotes')->dailyAt('00:15')->withoutOverlapping(10);
Schedule::command('crm:claims-deadline-alerts')->dailyAt('08:00')->withoutOverlapping(10);
