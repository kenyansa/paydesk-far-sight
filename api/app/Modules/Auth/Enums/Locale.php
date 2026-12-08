<?php

namespace App\Modules\Auth\Enums;

/**
 * Interface languages (EN/SW toggle).
 */
enum Locale: string
{
    case En = 'en';
    case Sw = 'sw';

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
