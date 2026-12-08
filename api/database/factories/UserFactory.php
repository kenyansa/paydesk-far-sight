<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Auth\Enums\Locale;
use App\Modules\Auth\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /** Cached hash so factories don't re-hash for every user. */
    protected static ?string $password = null;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => self::kenyanPhone(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => UserRole::Merchant,
            'email_verified_at' => now(),
            'locale' => Locale::En,
        ];
    }

    /** A random number in the 2547XXXXXXXX format the API expects. */
    public static function kenyanPhone(): string
    {
        return '2547'.fake()->numerify('########');
    }

    public function admin(): static
    {
        return $this->state(fn () => ['role' => UserRole::Admin]);
    }

    public function payer(): static
    {
        return $this->state(fn () => ['role' => UserRole::Payer]);
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }
}
