<?php

namespace App\Modules\Kyc\Enums;

/**
 * KYC document types. Private: business_cert, kra_pin, national_id.
 * Government: auth_letter, entity_id, national_id (officer).
 */
enum KycDocType: string
{
    case BusinessCert = 'business_cert';
    case KraPin = 'kra_pin';
    case NationalId = 'national_id';
    case AuthLetter = 'auth_letter';
    case EntityId = 'entity_id';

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
