<?php

namespace App\Modules\Reconciliation\Http\Resources;

use App\Models\ReconciliationRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ReconciliationRun */
class ReconciliationRunResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'from_date' => $this->from_date->toDateString(),
            'to_date' => $this->to_date->toDateString(),
            'status' => $this->status->value,
            'total_checked' => $this->total_checked,
            'total_mismatches' => $this->total_mismatches,
            // Payments checked that no item points at (orphan callbacks have no payment).
            'matched' => $this->when(isset($this->mismatched_payments_count),
                fn () => max(0, $this->total_checked - (int) $this->mismatched_payments_count)),
            'open_count' => $this->when(isset($this->open_items_count), fn () => (int) $this->open_items_count),
            'run_by' => $this->runner ? ['id' => $this->runner->id, 'name' => $this->runner->name] : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
