<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Modules\Payments\Enums\LedgerEntryType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Merchant ledger line. APPEND-ONLY (see AppendOnly): a reversal is a new
 * `reversal` row, never an edit. Amounts are whole KES.
 */
#[Fillable(['merchant_id', 'payment_id', 'type', 'amount', 'balance_after'])]
class LedgerEntry extends Model
{
    use AppendOnly;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'type' => LedgerEntryType::class,
            'amount' => 'integer',
            'balance_after' => 'integer',
        ];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
