<?php

namespace App\Modules\Reconciliation\Enums;

/**
 * The five mismatch types flagged by reconciliation (spec §3.3).
 */
enum MismatchType: string
{
    case CallbackSuccessPaymentNotSuccess = 'callback_success_payment_not_success';
    case PaymentSuccessNoCallback = 'payment_success_no_callback';
    case AmountMismatch = 'amount_mismatch';
    case DuplicateReceipt = 'duplicate_receipt';
    case StuckPending = 'stuck_pending';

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
