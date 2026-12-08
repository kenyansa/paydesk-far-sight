<?php

namespace App\Modules\Auth\Enums;

/**
 * User roles. `payer` uses the mobile app; it was added to the spec's merchant|admin.
 */
enum UserRole: string
{
    case Merchant = 'merchant';
    case Admin = 'admin';
    case Payer = 'payer';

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
