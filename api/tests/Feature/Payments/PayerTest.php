<?php

use App\Models\Merchant;
use App\Models\Payment;
use App\Models\User;
use App\Modules\Merchants\Enums\MerchantStatus;
use App\Modules\Payments\Enums\PaymentStatus;
use Laravel\Sanctum\Sanctum;

/*
 * Mobile app endpoints: search merchants, pay with own phone, poll, history.
 */
beforeEach(function () {
    $this->payer = User::factory()->payer()->create(['phone' => '254712345678']);
    Sanctum::actingAs($this->payer, ['payer']);
    $this->merchant = Merchant::factory()->active()->create(['business_name' => 'Kamau Academy']);
});

it('searches active merchants only, showing no private details', function () {
    Merchant::factory()->status(MerchantStatus::UnderReview)->create(['business_name' => 'Kamau Pending']);

    $this->getJson('/api/v1/public/merchants?q=kamau')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertExactJson(['data' => [['id' => $this->merchant->id, 'business_name' => 'Kamau Academy', 'type' => 'private']]]);
});

it('pays from the payer\'s own phone, idempotently', function () {
    $response = $this->withHeader('Idempotency-Key', 'tap-1')
        ->postJson('/api/v1/pay', ['merchant_id' => $this->merchant->id, 'amount' => 300, 'payer_phone' => '254799999999'])
        ->assertStatus(202)
        ->assertJsonPath('data.payer_phone', '254712345678')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.merchant.business_name', 'Kamau Academy');

    expect($response->json('data.reference'))->toStartWith('APP-');
    expect(Payment::sole()->idempotency_key)->toBe("payer:{$this->payer->id}:tap-1");

    $this->withHeader('Idempotency-Key', 'tap-1')
        ->postJson('/api/v1/pay', ['merchant_id' => $this->merchant->id, 'amount' => 300])
        ->assertHeader('Idempotent-Replayed', 'true')
        ->assertJsonPath('data.id', $response->json('data.id'));

    $this->withHeader('Idempotency-Key', 'tap-1')
        ->postJson('/api/v1/pay', ['merchant_id' => $this->merchant->id, 'amount' => 301])
        ->assertStatus(409);
});

it('refuses merchants that cannot collect', function () {
    $pending = Merchant::factory()->status(MerchantStatus::Submitted)->create();

    $this->withHeader('Idempotency-Key', 'a')->postJson('/api/v1/pay', ['merchant_id' => $pending->id, 'amount' => 10])
        ->assertForbidden()->assertJsonPath('code', 'merchant_not_active');
    $this->withHeader('Idempotency-Key', 'b')->postJson('/api/v1/pay', ['merchant_id' => 999999, 'amount' => 10])
        ->assertNotFound();
    $this->flushHeaders()->postJson('/api/v1/pay', ['merchant_id' => $this->merchant->id, 'amount' => 10])
        ->assertStatus(400)->assertJsonPath('code', 'idempotency_key_required');
});

it('shows only payments made with the payer\'s phone', function () {
    $own = Payment::factory()->for($this->merchant)->status(PaymentStatus::Success)->create(['payer_phone' => '254712345678']);
    $someoneElse = Payment::factory()->for($this->merchant)->create(['payer_phone' => '254700000009']);

    $this->getJson("/api/v1/pay/{$own->id}")->assertOk()->assertJsonPath('data.merchant.business_name', 'Kamau Academy');
    $this->getJson("/api/v1/pay/{$someoneElse->id}")->assertNotFound();

    $this->getJson('/api/v1/pay/history')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $own->id);
});

it('keeps payer endpoints away from merchants', function () {
    actingAsMerchant($this->merchant);

    $this->getJson('/api/v1/pay/history')->assertForbidden()->assertJsonPath('code', 'forbidden_role');
});
