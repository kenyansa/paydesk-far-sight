<?php

namespace App\Modules\Merchants\Enums;

/**
 * Private business or government entity; decides form fields and required KYC documents.
 */
enum MerchantType: string
{
    case Private = 'private';
    case Government = 'government';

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
