<?php

namespace App\Models;

use App\Modules\Auth\Enums\OtpPurpose;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A one-time password challenge. Only the hash of the code is stored.
 *
 * Clients only ever see `public_id` (as challenge_id), a random UUID, never
 * the sequential primary key, so challenges cannot be enumerated.
 */
#[Fillable(['user_id', 'code_hash', 'purpose', 'expires_at'])]
#[Hidden(['id', 'code_hash'])]
class OtpChallenge extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'purpose' => OtpPurpose::class,
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    /** HasUuids fills public_id on create; the integer `id` stays the primary key. */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /** Fully random (v4) rather than time-ordered (v7): nothing to predict. */
    public function newUniqueId(): string
    {
        return (string) Str::uuid();
    }

    /** Route-model binding by public id, e.g. /auth/verify-otp with {challenge}. */
    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
