<?php

namespace App\Models;

use App\Modules\Auth\Enums\Locale;
use App\Modules\Auth\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Any person who logs in: merchant owner, admin or payer (mobile app).
 * `role` is deliberately not fillable: it is set explicitly by registration
 * and seeding code, never mass-assigned from request input.
 */
#[Fillable(['name', 'email', 'phone', 'password', 'locale'])]
#[Hidden(['password'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'locale' => Locale::class,
        ];
    }

    /** The merchant this user owns (merchant role only). */
    public function merchant(): HasOne
    {
        return $this->hasOne(Merchant::class);
    }

    public function otpChallenges(): HasMany
    {
        return $this->hasMany(OtpChallenge::class);
    }

    public function hasRole(UserRole $role): bool
    {
        return $this->role === $role;
    }
}
