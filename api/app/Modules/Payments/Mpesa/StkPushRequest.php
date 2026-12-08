<?php

namespace App\Modules\Payments\Mpesa;

/** What an STK Push needs. Amount is whole KES; phone is 2547XXXXXXXX. */
final readonly class StkPushRequest
{
    public function __construct(
        public int $amount,
        public string $phone,
        public string $reference,
        public ?string $description,
    ) {}
}
