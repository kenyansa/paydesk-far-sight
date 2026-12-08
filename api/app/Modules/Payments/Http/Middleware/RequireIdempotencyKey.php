<?php

namespace App\Modules\Payments\Http\Middleware;

use App\Support\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `idempotent`: the request must carry an Idempotency-Key header (1–200
 * visible ASCII characters, e.g. a UUID). The replay/conflict logic itself
 * lives in PaymentService, next to the unique index it relies on.
 */
class RequireIdempotencyKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key');

        if (! is_string($key) || $key === '') {
            throw new ApiException(__('The Idempotency-Key header is required.'), 'idempotency_key_required', 400);
        }
        if (! preg_match('/^[\x21-\x7E]{1,200}$/', $key)) {
            throw new ApiException(__('The Idempotency-Key header must be 1-200 visible ASCII characters.'), 'idempotency_key_invalid', 400);
        }

        return $next($request);
    }
}
