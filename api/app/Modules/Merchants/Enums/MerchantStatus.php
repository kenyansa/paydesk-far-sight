<?php

namespace App\Modules\Merchants\Enums;

/**
 * Merchant lifecycle. Allowed transitions are enforced by the merchant state machine (Phase 3):
 * draft → submitted → under_review → active | rejected; rejected → submitted; suspended is admin-only.
 */
enum MerchantStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case Active = 'active';
    case Rejected = 'rejected';
    case Suspended = 'suspended';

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
