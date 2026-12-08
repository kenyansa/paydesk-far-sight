<?php

use App\Models\Merchant;
use App\Models\Payment;
use App\Modules\Payments\Services\PaymentService;
use App\Modules\Payments\Services\PaymentStateMachine;

/*
 * Idempotency-Key (CLAUDE.md): same key + same body → original payment;
 * same key + different body → 409; unique per merchant.
 */
beforeEach(function () {
    $this->merchant = actingAsMerchant(Merchant::factory()->active()->create());
    $this->body = ['amount' => 1500, 'payer_phone' => '254712345678', 'reference' => 'INV-1', 'description' => 'Fees'];
});

it('requires the header', function () {
    $this->postJson('/api/v1/payments', $this->body)
        ->assertStatus(400)
        ->assertExactJson(['message' => 'The Idempotency-Key header is required.', 'code' => 'idempotency_key_required']);

    $this->withHeader('Idempotency-Key', str_repeat('x', 201))->postJson('/api/v1/payments', $this->body)
        ->assertStatus(400)->assertJsonPath('code', 'idempotency_key_invalid');
});

it('replays the original payment for the same key and body', function () {
    $first = $this->withHeader('Idempotency-Key', 'key-1')->postJson('/api/v1/payments', $this->body)->assertStatus(202);

    $this->withHeader('Idempotency-Key', 'key-1')->postJson('/api/v1/payments', $this->body)
        ->assertStatus(202)
        ->assertHeader('Idempotent-Replayed', 'true')
        ->assertJsonPath('data.id', $first->json('data.id'))
        ->assertJsonPath('data.status', 'pending');

    expect(Payment::count())->toBe(1)->and(fakeMpesa()->pushes)->toHaveCount(1);
});

it('treats a blank description like a missing one', function () {
    $this->withHeader('Idempotency-Key', 'key-1')->postJson('/api/v1/payments', [...$this->body, 'description' => null]);

    $this->withHeader('Idempotency-Key', 'key-1')->postJson('/api/v1/payments', [...$this->body, 'description' => '  '])
        ->assertStatus(202)->assertHeader('Idempotent-Replayed', 'true');
});

it('answers 409 for the same key with a different body', function () {
    $this->withHeader('Idempotency-Key', 'key-1')->postJson('/api/v1/payments', $this->body);

    $this->withHeader('Idempotency-Key', 'key-1')->postJson('/api/v1/payments', [...$this->body, 'amount' => 1501])
        ->assertStatus(409)
        ->assertJsonPath('code', 'idempotency_conflict');

    expect(Payment::count())->toBe(1);
});

it('scopes keys to the merchant', function () {
    $this->withHeader('Idempotency-Key', 'shared-key')->postJson('/api/v1/payments', $this->body)->assertStatus(202);

    actingAsMerchant(Merchant::factory()->active()->create());
    $this->withHeader('Idempotency-Key', 'shared-key')->postJson('/api/v1/payments', $this->body)
        ->assertStatus(202)->assertHeader('Idempotent-Replayed', 'false');

    expect(Payment::count())->toBe(2);
});

it('replays instead of failing when a concurrent request wins the race', function () {
    // The concurrent request already committed this key…
    $winner = Payment::factory()->for($this->merchant)->create([...$this->body, 'idempotency_key' => 'race']);

    // …but this request's first lookup ran before that commit, so it tries to insert too.
    $service = new class(app(PaymentStateMachine::class)) extends PaymentService
    {
        private bool $first = true;

        protected function findByKey(Merchant $merchant, string $key): ?Payment
        {
            if ($this->first) {
                $this->first = false;

                return null;
            }

            return parent::findByKey($merchant, $key);
        }
    };

    [$payment, $replayed] = $service->create($this->merchant, $this->body, 'race', $this->merchant->user);

    expect($replayed)->toBeTrue()
        ->and($payment->id)->toBe($winner->id)
        ->and(Payment::count())->toBe(1);
});
