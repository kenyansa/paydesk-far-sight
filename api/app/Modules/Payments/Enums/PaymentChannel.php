<?php

namespace App\Modules\Payments\Enums;

/**
 * How a payment is collected. `card` is a mocked sandbox flow.
 */
enum PaymentChannel: string
{
    case Mpesa = 'mpesa';
    case Card = 'card';

    /**
     * All backing values, e.g. for validation rules.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
