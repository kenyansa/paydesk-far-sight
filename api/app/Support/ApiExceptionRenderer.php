<?php

namespace App\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Turns any exception into the single API error shape (spec §5):
 *
 *   { "message": "Validation failed", "code": "validation_error", "errors": { "phone": ["Invalid format"] } }
 *
 * `errors` is only present for validation failures. Feature code that needs a
 * specific code (e.g. merchant_not_active, idempotency_conflict) throws
 * ApiException with that code.
 */
final class ApiExceptionRenderer
{
    public static function render(Throwable $e): JsonResponse
    {
        return match (true) {
            $e instanceof ApiException => self::json($e->getMessage(), $e->errorCode, $e->status, $e->errors ?: null, $e->headers),

            $e instanceof ValidationException => self::json(__('Validation failed'), 'validation_error', 422, $e->errors()),

            $e instanceof AuthenticationException => self::json(__('Unauthenticated.'), 'unauthenticated', 401),

            $e instanceof AuthorizationException, $e instanceof AccessDeniedHttpException => self::json(
                __('This action is unauthorized.'), 'forbidden', 403,
            ),

            // ModelNotFoundException is usually wrapped in NotFoundHttpException by then.
            $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => self::json(
                __('Resource not found.'), 'not_found', 404,
            ),

            // Expired or tampered signed URL (KYC file links).
            $e instanceof InvalidSignatureException => self::json(
                __('This link has expired or is invalid.'), 'invalid_signature', 403,
            ),

            $e instanceof ThrottleRequestsException => self::json(
                __('Too many requests. Please try again later.'), 'too_many_requests', 429, null, $e->getHeaders(),
            ),

            // e.g. a policy's denyAsNotFound(), or abort(404).
            $e instanceof HttpExceptionInterface && $e->getStatusCode() === 404 => self::json(
                __('Resource not found.'), 'not_found', 404,
            ),

            $e instanceof HttpExceptionInterface => self::json(
                $e->getMessage() ?: __('Request failed.'), 'http_error', $e->getStatusCode(), null, $e->getHeaders(),
            ),

            // Unexpected errors: never leak internals unless debugging locally.
            default => self::json(
                config('app.debug') ? $e->getMessage() : __('Server error.'), 'server_error', 500,
            ),
        };
    }

    /**
     * @param  array<string, list<string>>|null  $errors
     * @param  array<string, string>  $headers
     */
    private static function json(string $message, string $code, int $status, ?array $errors = null, array $headers = []): JsonResponse
    {
        $body = ['message' => $message, 'code' => $code];
        if ($errors !== null) {
            $body['errors'] = $errors;
        }

        return new JsonResponse($body, $status, $headers);
    }
}
