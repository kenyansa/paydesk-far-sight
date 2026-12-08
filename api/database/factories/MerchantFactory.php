<?php

namespace Database\Factories;

use App\Models\Merchant;
use App\Models\User;
use App\Modules\Merchants\Enums\MerchantStatus;
use App\Modules\Merchants\Enums\MerchantType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Defaults to a private business in `draft`. Factories run unguarded, so the
 * status states below can set fields that are not mass-assignable in app code.
 *
 * @extends Factory<Merchant>
 */
class MerchantFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => MerchantType::Private,
            'business_name' => fake()->company(),
            'registration_no' => 'PVT-'.fake()->bothify('??####??'),
            'kra_pin' => 'P'.fake()->numerify('#########').fake()->randomLetter(),
            'entity_code' => null,
            'department' => null,
            'status' => MerchantStatus::Draft,
            'shortcode' => config('services.mpesa.shortcode'),
        ];
    }

    public function government(): static
    {
        return $this->state(fn () => [
            'type' => MerchantType::Government,
            'business_name' => 'County Government of '.fake()->city(),
            'registration_no' => null,
            'kra_pin' => null,
            'entity_code' => 'GOV-'.fake()->numerify('####'),
            'department' => fake()->randomElement(['Revenue', 'Health', 'Lands', 'Trade']),
        ]);
    }

    public function status(MerchantStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    public function active(): static
    {
        return $this->state(fn () => [
            'status' => MerchantStatus::Active,
            'reviewed_at' => now(),
        ]);
    }
}
