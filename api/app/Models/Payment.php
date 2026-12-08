<?php

namespace App\Models;

use App\Modules\Payments\Enums\PaymentChannel;
use App\Modules\Payments\Enums\PaymentStatus;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A payment request. `amount` is whole KES (integer). Only the request fields
 * are fillable: status and M-Pesa result fields change exclusively through
 * PaymentStateMachine (Phase 4), which also writes payment_events and audit rows.
 */
#[Fillable(['reference', 'description', 'amount', 'payer_phone', 'channel', 'idempotency_key'])]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'channel' => PaymentChannel::class,
            'status' => PaymentStatus::class,
            'result_code' => 'integer',
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    /** Status timeline, oldest first. */
    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class)->orderBy('created_at')->orderBy('id');
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }
}
