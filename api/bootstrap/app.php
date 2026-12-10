<?php

use App\Http\Middleware\SetLocaleFromRequest;
use App\Modules\Auth\Http\Middleware\EnsureRole;
use App\Modules\Merchants\Http\Middleware\EnsureMerchantActive;
use App\Modules\Payments\Http\Middleware\RequireIdempotencyKey;
use App\Modules\Payments\Http\Middleware\VerifyMpesaCallback;
use App\Support\ApiExceptionRenderer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        // Every API route lives under /api/v1 (spec §5).
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
    )
    // Module commands (payments:sweep, mpesa:simulate, reconciliation:run,
    // kyc:restore-missing-files) live outside app/Console.
    ->withCommands([
        __DIR__.'/../app/Modules/Kyc/Console',
        __DIR__.'/../app/Modules/Payments/Console',
        __DIR__.'/../app/Modules/Reconciliation/Console',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        // First on every API route, so even auth and rate-limit errors follow Accept-Language.
        $middleware->api(prepend: [SetLocaleFromRequest::class]);

        $middleware->alias([
            // ->middleware('role:merchant') or 'role:merchant,admin'
            'role' => EnsureRole::class,
            // Payment routes: 403 merchant_not_active until KYC is approved.
            'merchant.active' => EnsureMerchantActive::class,
            // POST /payments, /pay, retry: Idempotency-Key header required.
            'idempotent' => RequireIdempotencyKey::class,
            // Daraja callback: URL secret + optional IP allowlist.
            'mpesa.callback' => VerifyMpesaCallback::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // All API errors use one shape: { message, code, errors? }.
        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiExceptionRenderer::render($e);
            }

            return null; // fall back to Laravel's default rendering
        });
    })->create();
