<?php

namespace App\Modules\Audit;

use App\Models\KycDocument;
use App\Models\Merchant;
use App\Models\Payment;
use App\Models\ReconciliationItem;
use App\Models\ReconciliationRun;
use App\Models\User;

/**
 * Short public names for the models audit rows point at. The API speaks
 * these ("payment") instead of PHP class names (audit_logs.entity_type).
 */
final class EntityTypes
{
    public const MAP = [
        'user' => User::class,
        'merchant' => Merchant::class,
        'kyc_document' => KycDocument::class,
        'payment' => Payment::class,
        'reconciliation_run' => ReconciliationRun::class,
        'reconciliation_item' => ReconciliationItem::class,
    ];

    public static function toClass(string $name): ?string
    {
        return self::MAP[$name] ?? null;
    }

    public static function toName(?string $class): ?string
    {
        if ($class === null) {
            return null;
        }

        return array_search($class, self::MAP, true) ?: class_basename($class);
    }
}
