<?php

namespace Database\Factories;

use App\Models\Merchant;
use App\Models\Payment;
use App\Modules\Payments\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Builds payments directly in a given status, with the M-Pesa fields that
 * status implies. This bypasses PaymentStateMachine: use it for fixtures and
 * seed data only, never as a model for how app code changes a payment.
 *
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'merchant_id' => Merchant::factory()->active(),
            'reference' => 'INV-'.fake()->unique()->numerify('#####'),
            'description' => fake()->randomElement(['School fees', 'Invoice payment', 'Rent', 'Supplies', null]),
            'amount' => fake()->numberBetween(10, 50_000), // whole KES
            'payer_phone' => UserFactory::kenyanPhone(),
            'channel' => 'mpesa',
            'status' => PaymentStatus::Initiated,
            'idempotency_key' => (string) Str::uuid(),
        ];
    }

    /** Puts the payment in $status and fills the fields that go with it. */
    public function status(PaymentStatus $status): static
    {
        return $this->state(function () use ($status) {
            $sent = [
                'merchant_request_id' => fake()->numerify('#####-########-#'),
                'checkout_request_id' => 'ws_CO_'.fake()->unique()->numerify('##############'),
                'expires_at' => now()->addSeconds(config('services.mpesa.stk_expiry_seconds')),
            ];

            return match ($status) {
                PaymentStatus::Initiated => ['status' => $status],
                PaymentStatus::Pending => ['status' => $status] + $sent,
                PaymentStatus::Success, PaymentStatus::Reversed => ['status' => $status] + $sent + [
                    'result_code' => 0,
                    'mpesa_receipt' => strtoupper(fake()->unique()->bothify('??#?#??##?')),
                    'paid_at' => now(),
                ],
                PaymentStatus::Failed => ['status' => $status] + $sent + [
                    'result_code' => 1,
                    'failure_reason' => 'The balance is insufficient for the transaction.',
                ],
                PaymentStatus::Cancelled => ['status' => $status] + $sent + [
                    'result_code' => 1032,
                    'failure_reason' => 'Request cancelled by user.',
                ],
                PaymentStatus::Timeout => ['status' => $status] + $sent + [
                    'expires_at' => now()->subMinutes(5),
                    'failure_reason' => 'No response from payer before expiry.',
                ],
            };
        });
    }
}
