<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Scheduled tasks, run by the `scheduler` container (php artisan schedule:work).
 */

// Resolve pending payments past expires_at via STK Query (spec §3.2).
Schedule::command('payments:sweep')->everyMinute()->withoutOverlapping();

// Nightly reconciliation of the previous Nairobi day (spec §3.3).
Schedule::command('reconciliation:run')->dailyAt('00:30')->timezone('Africa/Nairobi')->withoutOverlapping();
