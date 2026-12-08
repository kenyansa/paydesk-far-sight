<?php

namespace App\Models;

use App\Modules\Auth\Enums\OtpPurpose;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A one-time password challenge. Only the hash of the code is stored. */
#[Fillable(['user_id', 'code_hash', 'purpose', 'expires_at'])]
#[Hidden(['code_hash'])]
class OtpChallenge extends Model
{
    protected function casts(): array
    {
        return [
            'purpose' => OtpPurpose::class,
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
