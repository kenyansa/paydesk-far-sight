<?php

namespace App\Modules\Kyc\Enums;

/**
 * Review status of a single KYC document.
 */
enum KycDocumentStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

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
