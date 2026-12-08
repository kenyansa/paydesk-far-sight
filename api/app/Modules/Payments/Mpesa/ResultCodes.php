<?php

namespace App\Modules\Payments\Mpesa;

use App\Modules\Payments\Enums\PaymentStatus;

/**
 * Daraja STK ResultCode → payment outcome (spec §3.2). Used by both the
 * callback job and the timeout sweeper so they always agree.
 *
 *   0     success
 *   1032  cancelled (payer dismissed the prompt)
 *   1     failed: insufficient funds
 *   2001  failed: wrong PIN
 *   other failed, with Safaricom's own description
 */
final class ResultCodes
{
    public const SUCCESS = 0;

    public const INSUFFICIENT_FUNDS = 1;

    public const CANCELLED = 1032;

    public const WRONG_PIN = 2001;

    /** @return array{0: PaymentStatus, 1: string|null} status and failure reason */
    public static function outcome(int $code, ?string $desc): array
    {
        return match ($code) {
            self::SUCCESS => [PaymentStatus::Success, null],
            self::CANCELLED => [PaymentStatus::Cancelled, 'The payer cancelled the M-Pesa prompt.'],
            self::INSUFFICIENT_FUNDS => [PaymentStatus::Failed, 'The payer has insufficient M-Pesa balance.'],
            self::WRONG_PIN => [PaymentStatus::Failed, 'The payer entered a wrong M-Pesa PIN.'],
            default => [PaymentStatus::Failed, mb_substr($desc ?: "M-Pesa error {$code}.", 0, 255)],
        };
    }

    /** Typical Daraja descriptions, used by the simulator to build realistic callbacks. */
    public static function description(int $code): string
    {
        return match ($code) {
            self::SUCCESS => 'The service request is processed successfully.',
            self::CANCELLED => 'Request cancelled by user',
            self::INSUFFICIENT_FUNDS => 'The balance is insufficient for the transaction',
            self::WRONG_PIN => 'The initiator information is invalid.',
            1037 => 'DS timeout user cannot be reached',
            default => "Simulated M-Pesa result {$code}",
        };
    }
}
