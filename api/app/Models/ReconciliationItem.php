<?php

namespace App\Models;

use App\Modules\Reconciliation\Enums\MismatchType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A single mismatch found by a reconciliation run; resolved by an admin with a note. */
#[Fillable(['run_id', 'payment_id', 'callback_id', 'type', 'details'])]
class ReconciliationItem extends Model
{
    protected function casts(): array
    {
        return [
            'type' => MismatchType::class,
            'details' => 'array',
            'resolved_at' => 'datetime',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(ReconciliationRun::class, 'run_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function callback(): BelongsTo
    {
        return $this->belongsTo(MpesaCallback::class, 'callback_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
