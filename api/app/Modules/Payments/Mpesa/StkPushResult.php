<?php

namespace App\Modules\Payments\Mpesa;

/** Safaricom accepted the STK Push; the outcome arrives later by callback. */
final readonly class StkPushResult
{
    public function __construct(
        public string $merchantRequestId,
        public string $checkoutRequestId,
        public ?string $customerMessage = null,
    ) {}
}
