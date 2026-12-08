<?php

namespace App\Support;

use RuntimeException;

/**
 * An expected API error with a machine-readable code, rendered by
 * ApiExceptionRenderer as { message, code, errors? }.
 *
 *   throw new ApiException('Merchant is not active.', 'merchant_not_active', 403);
 */
class ApiException extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $errors
     * @param  array<string, string>  $headers
     */
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $status = 400,
        public readonly array $errors = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($message);
    }
}
