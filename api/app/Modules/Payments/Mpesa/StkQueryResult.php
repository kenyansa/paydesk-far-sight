<?php

namespace App\Modules\Payments\Mpesa;

/**
 * Result of an STK Query:
 *   completed   Safaricom knows the outcome (resultCode/resultDesc set)
 *   processing  the payer has not finished yet / outcome unknown
 *   error       the query itself failed (network, auth, bad request)
 */
final readonly class StkQueryResult
{
    public const COMPLETED = 'completed';

    public const PROCESSING = 'processing';

    public const ERROR = 'error';

    private function __construct(
        public string $state,
        public ?int $resultCode = null,
        public ?string $resultDesc = null,
    ) {}

    public static function completed(int $resultCode, string $resultDesc): self
    {
        return new self(self::COMPLETED, $resultCode, $resultDesc);
    }

    public static function processing(?string $desc = null): self
    {
        return new self(self::PROCESSING, null, $desc);
    }

    public static function error(string $desc): self
    {
        return new self(self::ERROR, null, $desc);
    }
}
