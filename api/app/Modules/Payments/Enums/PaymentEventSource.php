<?php

namespace App\Modules\Payments\Enums;

/**
 * What caused a payment status change (payment_events.source).
 */
enum PaymentEventSource: string
{
    case Api = 'api';
    case Callback = 'callback';
    case Sweeper = 'sweeper';
    case Admin = 'admin';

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
