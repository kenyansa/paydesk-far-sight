<?php

namespace App\Modules\Kyc;

use App\Modules\Kyc\Enums\KycDocType;
use App\Modules\Merchants\Enums\MerchantType;

/**
 * Which documents each merchant type must upload (spec §3.1), and the upload
 * limits. The web checklist and GET /merchant/kyc/requirements read from here.
 */
final class KycRequirements
{
    /** Extensions accepted for KYC files, checked against the file's content. */
    public const EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png'];

    public const MIME_TYPES = ['application/pdf', 'image/jpeg', 'image/png'];

    /** @return list<KycDocType> */
    public static function for(MerchantType $type): array
    {
        return match ($type) {
            MerchantType::Private => [KycDocType::BusinessCert, KycDocType::KraPin, KycDocType::NationalId],
            MerchantType::Government => [KycDocType::AuthLetter, KycDocType::EntityId, KycDocType::NationalId],
        };
    }

    public static function isRequired(MerchantType $type, KycDocType $docType): bool
    {
        return in_array($docType, self::for($type), true);
    }

    public static function maxKilobytes(): int
    {
        return (int) config('paydesk.kyc.max_upload_kb');
    }
}
