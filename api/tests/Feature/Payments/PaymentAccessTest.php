<?php

use App\Models\Merchant;
use App\Models\Payment;
use App\Modules\Payments\Enums\PaymentStatus;
use Illuminate\Support\Str;

/*
 * Listing, detail, retry, admin view and cross-merchant isolation.
 */
beforeEach(function () {
    $this->merchant = Merchant::factory()->active()->create();
    $this->other = Merchant::factory()->active()->create();
    $this->mine = Payment::factory()->for($this->merchant)->status(PaymentStatus::Failed)->create(['reference' => 'INV-MINE']);
    $this->theirs = Payment::factory()->for($this->other)->status(PaymentStatus::Success)->create(['reference' => 'INV-THEIRS']);
    actingAsMerchant($this->merchant);
});

it('lists only the merchant\'s own payments', function () {
    $this->getJson('/api/v1/payments')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $this->mine->id);
});

it('filters by status, search and date', function () {
    Payment::factory()->for($this->merchant)->status(PaymentStatus::Pending)->create(['reference' => 'ORDER-77', 'payer_phone' => '254700111222']);

    $this->getJson('/api/v1/payments?status=pending')->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/payments?q=order-7')->assertJsonPath('data.0.reference', 'ORDER-77');
    $this->getJson('/api/v1/payments?q=700111')->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/payments?from='.now()->addDay()->toDateString())->assertJsonPath('meta.total', 0);
    $this->getJson('/api/v1/payments?from=2026-12-09&to=2026-12-01')->assertUnprocessable();
    $this->getJson('/api/v1/payments?status=bogus')->assertUnprocessable();
});

it('shows the timeline of an own payment and 404s for anyone else\'s', function () {
    $this->getJson("/api/v1/payments/{$this->mine->id}")->assertOk()->assertJsonStructure(['data' => ['events']]);

    $this->getJson("/api/v1/payments/{$this->theirs->id}")
        ->assertNotFound()
        ->assertExactJson(['message' => 'Resource not found.', 'code' => 'not_found']);
    $this->withHeader('Idempotency-Key', 'k')->postJson("/api/v1/payments/{$this->theirs->id}/retry")->assertNotFound();
});

it('retries a failed payment as a new linked payment, idempotently', function () {
    $key = (string) Str::uuid();

    $new = $this->withHeader('Idempotency-Key', $key)->postJson("/api/v1/payments/{$this->mine->id}/retry")
        ->assertStatus(202)
        ->assertJsonPath('data.reference', 'INV-MINE')
        ->assertJsonPath('data.status', 'pending')
        ->json('data');

    expect($new['id'])->not->toBe($this->mine->id)
        ->and(Payment::find($new['id'])->events->first()->payload)->toBe(['retry_of' => $this->mine->id])
        ->and($this->mine->fresh()->status)->toBe(PaymentStatus::Failed);

    $this->withHeader('Idempotency-Key', $key)->postJson("/api/v1/payments/{$this->mine->id}/retry")
        ->assertHeader('Idempotent-Replayed', 'true')
        ->assertJsonPath('data.id', $new['id']);
});

it('only retries failed or timed-out payments', function () {
    $pending = Payment::factory()->for($this->merchant)->status(PaymentStatus::Pending)->create();

    $this->withHeader('Idempotency-Key', 'k')->postJson("/api/v1/payments/{$pending->id}/retry")
        ->assertStatus(409)->assertJsonPath('code', 'payment_not_retryable');
});

it('lets admins see every payment with the merchant name', function () {
    actingAsAdmin();

    $this->getJson('/api/v1/admin/payments')->assertOk()->assertJsonPath('meta.total', 2);
    $this->getJson("/api/v1/admin/payments?merchant_id={$this->other->id}")
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.merchant.business_name', $this->other->business_name);
    $this->getJson("/api/v1/admin/payments/{$this->theirs->id}")->assertOk();

    // Admins do not create payments.
    $this->withHeader('Idempotency-Key', 'k')->postJson('/api/v1/payments', [])->assertForbidden();
});
