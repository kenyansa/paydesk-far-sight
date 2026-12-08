<?php

use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

/*
 * API routes. Everything here is prefixed with /api/v1 (bootstrap/app.php).
 * Module routes are added phase by phase (see plan.md).
 */

// Liveness/readiness for Docker and CI. No auth.
Route::get('/health', HealthController::class)->name('health');
