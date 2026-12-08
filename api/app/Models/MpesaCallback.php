<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A raw Daraja STK callback, stored as received before any processing.
 * processed_at / processing_error are filled in by ProcessMpesaCallback.
 */
#[Fillable(['checkout_request_id', 'result_code', 'payload', 'payload_hash'])]
class MpesaCallback extends Model
{
    protected function casts(): array
    {
        return [
            'result_code' => 'integer',
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    /** CallbackMetadata.Item [{Name, Value}, …] → [Name => Value] (empty unless ResultCode 0). */
    public function metadata(): array
    {
        $items = $this->payload['Body']['stkCallback']['CallbackMetadata']['Item'] ?? [];

        return collect(is_array($items) ? $items : [])
            ->filter(fn ($item) => is_array($item) && isset($item['Name']))
            ->mapWithKeys(fn ($item) => [$item['Name'] => $item['Value'] ?? null])
            ->all();
    }

    public function receiptNumber(): ?string
    {
        $receipt = $this->metadata()['MpesaReceiptNumber'] ?? null;

        return is_scalar($receipt) && $receipt !== '' ? (string) $receipt : null;
    }

    /** The amount M-Pesa reports, in whole KES, or null if absent. */
    public function reportedAmount(): ?int
    {
        $amount = $this->metadata()['Amount'] ?? null;

        return is_numeric($amount) ? (int) $amount : null;
    }
}
