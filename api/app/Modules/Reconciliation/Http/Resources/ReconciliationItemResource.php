<?php

namespace App\Modules\Reconciliation\Http\Resources;

use App\Models\ReconciliationItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ReconciliationItem */
class ReconciliationItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'run_id' => $this->run_id,
            'type' => $this->type->value,
            'details' => $this->details ?? (object) [],
            'payment' => $this->payment ? [
                'id' => $this->payment->id,
                'reference' => $this->payment->reference,
                'amount' => $this->payment->amount,
                'status' => $this->payment->status->value,
                'payer_phone' => $this->payment->payer_phone,
                'mpesa_receipt' => $this->payment->mpesa_receipt,
                'merchant' => $this->payment->merchant
                    ? ['id' => $this->payment->merchant->id, 'business_name' => $this->payment->merchant->business_name]
                    : null,
            ] : null,
            'callback_id' => $this->callback_id,
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'resolved_by' => $this->resolver ? ['id' => $this->resolver->id, 'name' => $this->resolver->name] : null,
            'resolution_note' => $this->resolution_note,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
