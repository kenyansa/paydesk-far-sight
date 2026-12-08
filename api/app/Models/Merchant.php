<?php

namespace App\Models;

use App\Modules\Merchants\Enums\MerchantStatus;
use App\Modules\Merchants\Enums\MerchantType;
use Database\Factories\MerchantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A business (private) or government entity that collects payments.
 * `status` and review fields are not fillable: they only change through the
 * merchant state machine (Phase 3).
 */
#[Fillable(['type', 'business_name', 'registration_no', 'kra_pin', 'entity_code', 'department', 'shortcode'])]
class Merchant extends Model
{
    /** @use HasFactory<MerchantFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => MerchantType::class,
            'status' => MerchantStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function kycDocuments(): HasMany
    {
        return $this->hasMany(KycDocument::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    /** Only active (KYC-approved) merchants may collect payments. */
    public function isActive(): bool
    {
        return $this->status === MerchantStatus::Active;
    }
}
