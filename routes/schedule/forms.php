<?php

use Illuminate\Support\Facades\Schedule;

// Forms module: temporary uploads of abandoned drafts are deleted after 24 hours.
Schedule::command('forms:purge-temp-uploads')->hourly()->withoutOverlapping();
