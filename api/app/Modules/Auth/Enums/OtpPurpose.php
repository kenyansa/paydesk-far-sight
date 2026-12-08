<?php

namespace App\Modules\Auth\Enums;

/**
 * What a one-time password is for.
 */
enum OtpPurpose: string
{
    case Login = 'login';
    case EmailVerify = 'email_verify';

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
