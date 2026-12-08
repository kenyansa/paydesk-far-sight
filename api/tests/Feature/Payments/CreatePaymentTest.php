<?php

use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\Payment;
use App\Modules\Merchants\Enums\MerchantStatus;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Jobs\InitiateStkPush;
use App\Modules\Payments\Mpesa\MpesaRejectedException;
use App\Modules\Payments\Mpesa\MpesaUnavailableException;
use App\Modules\Payments\Services\PaymentStateMachine;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
 * POST /payments → initiated → (InitiateStkPush) → pending (spec §3.2).
 * The test queue is sync, so the job runs as soon as the request commits.
 */
beforeEach(function () {
    $this->merchant = actingAsMerchant(Merchant::factory()->active()->create());
});

function createPayment(array $body = [], ?string $key = null): TestResponse
{
    return test()->withHeader('Idempotency-Key', $key ?? (string) Str::uuid())->postJson('/api/v1/payments', array_merge([
        'amount' => 1500,
        'payer_phone' => '254712345678',
        'reference' => 'INV-2041',
        'description' => 'School fees',
    ], $body));
}

it('accepts a payment, sends the STK Push and moves it to pending', function () {
    $this->freezeTime();

    $response = createPayment()
        ->assertStatus(202)
        ->assertHeader('Idempotent-Replayed', 'false')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.amount', 1500)
        ->assertJsonPath('data.expires_at', now()->addSeconds(120)->toIso8601String())
        ->assertJsonMissingPath('data.idempotency_key');

    expect($response->json('data.checkout_request_id'))->toStartWith('ws_CO_FAKE_');

    $push = fakeMpesa()->pushes[0];
    expect($push->amount)->toBe(1500)->and($push->phone)->toBe('254712345678');

    $payment = Payment::sole();
    expect($payment->events->map(fn ($e) => [$e->from_status?->value, $e->to_status->value, $e->source->value])->all())
        ->toBe([[null, 'initiated', 'api'], ['initiated', 'pending', 'api']]);

    expect(AuditLog::where('action', 'payment.created')->sole()->actor_id)->toBe($this->merchant->user_id);
    expect(AuditLog::where('action', 'payment.pending')->sole()->actor_id)->toBeNull();
});

it('returns 202 with status initiated when the push is still queued', function () {
    Queue::fake();

    createPayment()->assertStatus(202)->assertJsonPath('data.status', 'initiated');
    Queue::assertPushed(InitiateStkPush::class);
});

it('validates amount, phone and reference', function (array $body, string $field) {
    createPayment($body)->assertUnprocessable()->assertJsonValidationErrors($field);
    expect(Payment::count())->toBe(0);
})->with([
    'zero amount' => [['amount' => 0], 'amount'],
    'decimal amount' => [['amount' => 10.5], 'amount'],
    'too large' => [['amount' => 250_001], 'amount'],
    'local phone' => [['payer_phone' => '0712345678'], 'payer_phone'],
    'no reference' => [['reference' => ''], 'reference'],
]);

it('blocks merchants whose KYC is not approved', function (MerchantStatus $status) {
    actingAsMerchant(Merchant::factory()->status($status)->create());

    createPayment()->assertForbidden()->assertJsonPath('code', 'merchant_not_active');
    $this->getJson('/api/v1/payments')->assertForbidden()->assertJsonPath('code', 'merchant_not_active');
    expect(Payment::count())->toBe(0);
})->with([MerchantStatus::Draft, MerchantStatus::UnderReview, MerchantStatus::Rejected, MerchantStatus::Suspended]);

it('fails the payment when Safaricom refuses the push', function () {
    fakeMpesa()->failNextPush(new MpesaRejectedException('Invalid PhoneNumber'));

    createPayment()->assertStatus(202)
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.failure_reason', 'Invalid PhoneNumber');

    expect(Payment::sole()->events->last()->payload)->toBe(['stk_push' => 'rejected']);
});

it('retries when M-Pesa is unreachable, then fails after the last attempt', function () {
    Queue::fake();
    createPayment();
    $payment = Payment::sole();
    $job = new InitiateStkPush($payment->id);

    fakeMpesa()->failNextPush(new MpesaUnavailableException('timeout'));
    expect(fn () => $job->handle(fakeMpesa(), app(PaymentStateMachine::class)))->toThrow(MpesaUnavailableException::class);
    expect($payment->fresh()->status)->toBe(PaymentStatus::Initiated); // queue will retry

    $job->failed(new MpesaUnavailableException('timeout'));
    expect($payment->fresh())
        ->status->toBe(PaymentStatus::Failed)
        ->failure_reason->toBe('M-Pesa could not be reached. Please try again.');
});

it('does not push twice for the same payment', function () {
    createPayment();
    $payment = Payment::sole();

    (new InitiateStkPush($payment->id))->handle(fakeMpesa(), app(PaymentStateMachine::class));

    expect(fakeMpesa()->pushes)->toHaveCount(1);
});

it('rate limits payment creation at 30 per minute per merchant', function () {
    Queue::fake();
    foreach (range(1, 30) as $_) {
        createPayment()->assertStatus(202);
    }

    createPayment()->assertTooManyRequests()->assertJsonPath('code', 'too_many_requests');

    // Another merchant has its own budget.
    actingAsMerchant(Merchant::factory()->active()->create());
    createPayment()->assertStatus(202);
});
