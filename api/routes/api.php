<?php

use App\Http\Controllers\HealthController;
use App\Modules\Auth\Http\Controllers\AuthController;
use App\Modules\Auth\Http\Controllers\MeController;
use Illuminate\Support\Facades\Route;

/*
 * API routes. Everything here is prefixed with /api/v1 (bootstrap/app.php).
 * Module routes are added phase by phase (see plan.md).
 *
 * Rate limiters are defined in AppServiceProvider::configureRateLimiting().
 * Role gates: ->middleware('role:merchant') etc. (EnsureRole), always after auth:sanctum.
 */

// Liveness/readiness for Docker and CI. No auth.
Route::get('/health', HealthController::class)->name('health');

// --- Auth (public) ---
Route::prefix('auth')->name('auth.')->controller(AuthController::class)->group(function () {
    Route::post('/register', 'register')->middleware('throttle:register')->name('register');
    Route::post('/login', 'login')->middleware('throttle:login')->name('login');
    Route::post('/verify-otp', 'verifyOtp')->middleware('throttle:otp-verify')->name('verify-otp');
    Route::post('/verify-email', 'verifyEmail')->middleware('throttle:otp-verify')->name('verify-email');
    Route::post('/resend-otp', 'resendOtp')->middleware('throttle:otp-resend')->name('resend-otp');
});

// --- Signed in (any role) ---
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::get('/me', [MeController::class, 'show'])->name('me');
    Route::patch('/me/locale', [MeController::class, 'updateLocale'])->name('me.locale');
});
