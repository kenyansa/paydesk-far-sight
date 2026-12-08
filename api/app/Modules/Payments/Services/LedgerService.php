<?php

namespace App\Modules\Payments\Services;

use App\Models\LedgerEntry;
use App\Models\Merchant;
use App\Models\Payment;
use App\Modules\Payments\Enums\LedgerEntryType;
use Illuminate\Support\Facades\DB;

/**
 * Writes the merchant ledger. APPEND-ONLY: a credit per successful payment,
 * a reversal per reversed payment, each carrying the running balance.
 *
 * The merchant row is locked while the next balance is computed, so two
 * payments settling at once cannot both read the same previous balance.
 * The unique (payment_id, type) index makes a second credit impossible.
 * Call inside the transaction that changes the payment's status.
 */
class LedgerService
{
    public function credit(Payment $payment): LedgerEntry
    {
        return $this->append($payment, LedgerEntryType::Credit, $payment->amount);
    }

    public function reverse(Payment $payment): LedgerEntry
    {
        return $this->append($payment, LedgerEntryType::Reversal, -$payment->amount);
    }

    public static function balance(int $merchantId): int
    {
        return (int) (LedgerEntry::query()->where('merchant_id', $merchantId)->latest('id')->value('balance_after') ?? 0);
    }

    private function append(Payment $payment, LedgerEntryType $type, int $signedAmount): LedgerEntry
    {
        return DB::transaction(function () use ($payment, $type, $signedAmount) {
            Merchant::query()->whereKey($payment->merchant_id)->lockForUpdate()->firstOrFail();

            return LedgerEntry::create([
                'merchant_id' => $payment->merchant_id,
                'payment_id' => $payment->id,
                'type' => $type,
                'amount' => $signedAmount,
                'balance_after' => self::balance($payment->merchant_id) + $signedAmount,
            ]);
        });
    }
}
