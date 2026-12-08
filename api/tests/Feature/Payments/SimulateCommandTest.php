<?php

use App\Models\MpesaCallback;
use App\Models\Payment;
use App\Modules\Payments\Enums\PaymentStatus;
use Illuminate\Support\Facades\Mail;

/*
 * mpesa:simulate: the demo's way to complete a payment without Safaricom.
 */
beforeEach(fn () => Mail::fake());

it('completes a pending payment through the normal callback path', function () {
    $payment = Payment::factory()->status(PaymentStatus::Pending)->create();

    $this->artisan('mpesa:simulate', ['payment' => 'latest'])->assertSuccessful();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Success)
        ->and($payment->fresh()->mpesa_receipt)->toMatch('/^[A-Z0-9]{10}$/')
        ->and(MpesaCallback::sole()->processing_error)->toBeNull();
});

it('simulates failures by result code', function () {
    $payment = Payment::factory()->status(PaymentStatus::Pending)->create();

    $this->artisan('mpesa:simulate', ['payment' => $payment->id, '--code' => 1032])->assertSuccessful();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Cancelled);
});

it('explains when there is nothing to simulate', function () {
    $payment = Payment::factory()->create(); // initiated, no checkout id

    $this->artisan('mpesa:simulate', ['payment' => $payment->id])->assertFailed();
});
