<?php

namespace App\Modules\Payments\Http\Resources;

use App\Models\LedgerEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin LedgerEntry */
class LedgerEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            /** Signed whole KES: positive credit, negative reversal. */
            'amount' => $this->amount,
            'balance_after' => $this->balance_after,
            'payment' => $this->whenLoaded('payment', fn () => [
                'id' => $this->payment->id,
                'reference' => $this->payment->reference,
                'mpesa_receipt' => $this->payment->mpesa_receipt,
                'payer_phone' => $this->payment->payer_phone,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
