<?php

namespace App\Modules\Payments\Enums;

/**
 * Ledger entry kinds. The ledger is append-only.
 */
enum LedgerEntryType: string
{
    case Credit = 'credit';
    case Reversal = 'reversal';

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
