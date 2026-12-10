<?php

use App\Http\Controllers\HealthController;
use App\Modules\Audit\Http\Controllers\AuditLogController;
use App\Modules\Auth\Http\Controllers\AuthController;
use App\Modules\Auth\Http\Controllers\DemoController;
use App\Modules\Auth\Http\Controllers\MeController;
use App\Modules\Kyc\Http\Controllers\AdminKycController;
use App\Modules\Kyc\Http\Controllers\KycController;
use App\Modules\Kyc\Http\Controllers\KycFileController;
use App\Modules\Merchants\Http\Controllers\MerchantController;
use App\Modules\Payments\Http\Controllers\AdminPaymentController;
use App\Modules\Payments\Http\Controllers\DashboardController;
use App\Modules\Payments\Http\Controllers\LedgerController;
use App\Modules\Payments\Http\Controllers\MpesaCallbackController;
use App\Modules\Payments\Http\Controllers\PayerController;
use App\Modules\Payments\Http\Controllers\PaymentController;
use App\Modules\Reconciliation\Http\Controllers\ReconciliationController;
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

// Shared demo accounts for the login page ({ enabled: false } unless DEMO_MODE). No auth.
Route::get('/demo', DemoController::class)->name('demo');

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

// --- Merchant onboarding and KYC (role:merchant, always the caller's own merchant) ---
Route::middleware(['auth:sanctum', 'role:merchant'])->prefix('merchant')->name('merchant.')->group(function () {
    Route::get('/', [MerchantController::class, 'show'])->name('show');
    Route::patch('/', [MerchantController::class, 'update'])->name('update');

    Route::prefix('kyc')->name('kyc.')->controller(KycController::class)->group(function () {
        Route::get('/requirements', 'requirements')->name('requirements');
        Route::post('/documents', 'store')->name('documents.store');
        Route::delete('/documents/{document}', 'destroy')->whereNumber('document')->name('documents.destroy');
        Route::post('/submit', 'submit')->name('submit');
    });
});

// --- Admin KYC review (role:admin) ---
Route::middleware(['auth:sanctum', 'role:admin'])->prefix('admin')->name('admin.')
    ->controller(AdminKycController::class)->group(function () {
        Route::get('/kyc/queue', 'queue')->name('kyc.queue');
        Route::post('/kyc/documents/{document}/decision', 'decide')->name('kyc.documents.decide');
        Route::get('/merchants/{merchant}', 'show')->name('merchants.show');
        Route::post('/merchants/{merchant}/approve', 'approve')->name('merchants.approve');
        Route::post('/merchants/{merchant}/reject', 'reject')->name('merchants.reject');
        Route::post('/merchants/{merchant}/suspend', 'suspend')->name('merchants.suspend');
    });

// --- KYC file download: the short-lived signature is the authorisation (no token) ---
Route::get('/kyc/documents/{document}/file', KycFileController::class)
    ->middleware(['signed:relative', 'throttle:60,1'])
    ->name('kyc.documents.file');

// --- Payments (active merchants only: 403 merchant_not_active until KYC is approved) ---
Route::middleware(['auth:sanctum', 'role:merchant', 'merchant.active'])->prefix('payments')->name('payments.')
    ->controller(PaymentController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/export', 'export')->middleware('throttle:exports')->name('export');
        Route::post('/', 'store')->middleware(['throttle:payments', 'idempotent'])->name('store');
        Route::get('/{payment}', 'show')->whereNumber('payment')->name('show');
        Route::post('/{payment}/retry', 'retry')->whereNumber('payment')->middleware(['throttle:payments', 'idempotent'])->name('retry');
    });

Route::get('/dashboard/summary', DashboardController::class)
    ->middleware(['auth:sanctum', 'role:merchant', 'merchant.active'])
    ->name('dashboard.summary');

Route::get('/ledger', LedgerController::class)
    ->middleware(['auth:sanctum', 'role:merchant', 'merchant.active'])
    ->name('ledger');

Route::middleware(['auth:sanctum', 'role:admin'])->prefix('admin/payments')->name('admin.payments.')
    ->controller(AdminPaymentController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/export', 'export')->middleware('throttle:exports')->name('export');
        Route::get('/{payment}', 'show')->whereNumber('payment')->name('show');
        Route::post('/{payment}/reverse', 'reverse')->whereNumber('payment')->name('reverse');
    });

// --- Reconciliation and audit log (role:admin) ---
Route::middleware(['auth:sanctum', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::controller(ReconciliationController::class)->prefix('reconciliation')->name('reconciliation.')->group(function () {
        Route::get('/runs', 'index')->name('runs.index');
        Route::post('/runs', 'store')->middleware('throttle:10,1')->name('runs.store');
        Route::get('/runs/{run}', 'show')->whereNumber('run')->name('runs.show');
        Route::post('/items/{item}/resolve', 'resolve')->whereNumber('item')->name('items.resolve');
    });
    Route::get('/audit-logs', AuditLogController::class)->name('audit-logs');
});

// --- Payer (mobile app) ---
Route::middleware(['auth:sanctum', 'role:payer'])->controller(PayerController::class)->group(function () {
    Route::get('/public/merchants', 'merchants')->name('public.merchants');
    Route::post('/pay', 'pay')->middleware(['throttle:payments', 'idempotent'])->name('pay');
    Route::get('/pay/history', 'history')->name('pay.history');
    Route::get('/pay/{id}', 'show')->whereNumber('id')->name('pay.show');
});

// --- Daraja STK callback: no auth; URL secret (+ optional IP allowlist) checked by middleware ---
Route::post('/mpesa/callback/{secret}', MpesaCallbackController::class)
    ->middleware('mpesa.callback')
    ->name('mpesa.callback');
