<?php

namespace App\Models;

use App\Modules\Kyc\Enums\KycDocType;
use App\Modules\Kyc\Enums\KycDocumentStatus;
use Database\Factories\KycDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An uploaded KYC file on the private `kyc` disk. file_path is hidden from
 * JSON: clients only ever get a signed, short-lived URL.
 */
#[Fillable(['doc_type', 'file_path', 'original_name', 'mime', 'size'])]
#[Hidden(['file_path'])]
class KycDocument extends Model
{
    /** @use HasFactory<KycDocumentFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'doc_type' => KycDocType::class,
            'status' => KycDocumentStatus::class,
            'size' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
