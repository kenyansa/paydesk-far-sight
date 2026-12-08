<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Scheduled tasks, run by the `scheduler` container (php artisan schedule:work).
 */

// Resolve pending payments past expires_at via STK Query (spec §3.2).
Schedule::command('payments:sweep')->everyMinute()->withoutOverlapping();
