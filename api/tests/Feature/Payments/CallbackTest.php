<?php

use App\Models\AuditLog;
use App\Models\LedgerEntry;
use App\Models\MpesaCallback;
use App\Models\Payment;
use App\Models\User;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Mail\PaymentReceiptMail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

/*
 * POST /mpesa/callback/{secret} + ProcessMpesaCallback (spec §3.2, §7).
 */
beforeEach(function () {
    Mail::fake();
    $this->payment = Payment::factory()->status(PaymentStatus::Pending)->create(['amount' => 1500]);
});

it('acknowledges at once and processes a success: receipt, ledger, events, emails', function () {
    $payer = User::factory()->payer()->create(['phone' => $this->payment->payer_phone]);

    postCallback(stkCallback($this->payment, 0, ['MpesaReceiptNumber' => 'SKX1234567']))
        ->assertOk()
        ->assertExactJson(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);

    $payment = $this->payment->fresh();
    expect($payment->status)->toBe(PaymentStatus::Success)
        ->and($payment->mpesa_receipt)->toBe('SKX1234567')
        ->and($payment->result_code)->toBe(0)
        // 2026-12-08 14:30:05 in Nairobi (UTC+3)
        ->and($payment->paid_at->toIso8601String())->toBe('2026-12-08T11:30:05+00:00');

    $entry = LedgerEntry::sole();
    expect($entry->amount)->toBe(1500)->and($entry->balance_after)->toBe(1500)->and($entry->type->value)->toBe('credit');

    $event = $payment->events->last();
    expect($event->source->value)->toBe('callback')->and($event->payload['receipt'])->toBe('SKX1234567');
    expect(AuditLog::where('action', 'payment.success')->sole()->actor_id)->toBeNull();
    expect(MpesaCallback::sole())->processed_at->not->toBeNull()->processing_error->toBeNull();

    Mail::assertQueued(PaymentReceiptMail::class, 2);
    Mail::assertQueued(PaymentReceiptMail::class, fn ($m) => $m->hasTo($payer->email) && $m->forPayer);
    Mail::assertQueued(PaymentReceiptMail::class, fn ($m) => $m->hasTo($this->payment->merchant->user->email) && ! $m->forPayer);
});

it('stores the raw payload and acknowledges before processing', function () {
    Queue::fake();

    postCallback(stkCallback($this->payment))->assertOk()->assertJsonPath('ResultCode', 0);

    expect(MpesaCallback::sole())
        ->checkout_request_id->toBe($this->payment->checkout_request_id)
        ->processed_at->toBeNull()
        ->payload->toHaveKey('Body');
    expect($this->payment->fresh()->status)->toBe(PaymentStatus::Pending);
});

it('maps result codes to statuses', function (int $code, PaymentStatus $status, string $reason) {
    postCallback(stkCallback($this->payment, $code))->assertOk();

    expect($this->payment->fresh())
        ->status->toBe($status)
        ->result_code->toBe($code)
        ->failure_reason->toBe($reason)
        ->mpesa_receipt->toBeNull();
    expect(LedgerEntry::count())->toBe(0);
    Mail::assertNothingQueued();
})->with([
    'cancelled' => [1032, PaymentStatus::Cancelled, 'The payer cancelled the M-Pesa prompt.'],
    'insufficient funds' => [1, PaymentStatus::Failed, 'The payer has insufficient M-Pesa balance.'],
    'wrong PIN' => [2001, PaymentStatus::Failed, 'The payer entered a wrong M-Pesa PIN.'],
    'other code' => [1037, PaymentStatus::Failed, 'DS timeout user cannot be reached'],
]);

it('stores and processes a retried (identical) callback only once', function () {
    postCallback(stkCallback($this->payment))->assertOk();
    postCallback(stkCallback($this->payment))->assertOk()->assertJsonPath('ResultCode', 0);

    expect(MpesaCallback::count())->toBe(1)
        ->and(LedgerEntry::count())->toBe(1);
    Mail::assertQueued(PaymentReceiptMail::class, 1);
});

it('ignores a callback for a payment already in a final state', function () {
    postCallback(stkCallback($this->payment, 1032))->assertOk();
    postCallback(stkCallback($this->payment, 0))->assertOk(); // different hash, so it is stored

    expect($this->payment->fresh()->status)->toBe(PaymentStatus::Cancelled)
        ->and(LedgerEntry::count())->toBe(0)
        ->and(MpesaCallback::latest('id')->first()->processing_error)->toBe('ignored: payment already cancelled');
});

it('records callbacks for unknown or malformed requests without failing', function () {
    postCallback(['Body' => ['stkCallback' => ['CheckoutRequestID' => 'ws_CO_nope', 'ResultCode' => 0]]])->assertOk();
    postCallback(['hello' => 'world'])->assertOk();

    expect(MpesaCallback::orderBy('id')->pluck('processing_error')->all())->toBe([
        'unknown_checkout_request_id',
        'malformed: no CheckoutRequestID or ResultCode',
    ]);
});

it('still succeeds on an amount mismatch, and notes it for reconciliation', function () {
    postCallback(stkCallback($this->payment, 0, ['Amount' => 1400]))->assertOk();

    $payment = $this->payment->fresh();
    expect($payment->status)->toBe(PaymentStatus::Success)
        ->and($payment->events->last()->payload['amount_mismatch'])->toBe(['expected' => 1500, 'received' => 1400])
        ->and(LedgerEntry::sole()->amount)->toBe(1500);
});

it('refuses a receipt number already used by another payment', function () {
    Payment::factory()->status(PaymentStatus::Success)->create(['mpesa_receipt' => 'SKXDUPLICATE']);

    postCallback(stkCallback($this->payment, 0, ['MpesaReceiptNumber' => 'SKXDUPLICATE']))->assertOk();

    expect($this->payment->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and(LedgerEntry::count())->toBe(0)
        ->and(MpesaCallback::sole()->processing_error)->toBe('duplicate_receipt: SKXDUPLICATE');
});

it('answers 404 to a wrong secret and stores nothing', function () {
    $this->postJson('/api/v1/mpesa/callback/wrong-secret', stkCallback($this->payment))
        ->assertNotFound()
        ->assertJsonPath('code', 'not_found');

    expect(MpesaCallback::count())->toBe(0)
        ->and($this->payment->fresh()->status)->toBe(PaymentStatus::Pending);
});

it('enforces the IP allowlist when one is set', function () {
    config(['services.mpesa.allowed_ips' => ['196.201.214.0/24']]);
    postCallback(stkCallback($this->payment))->assertNotFound();

    config(['services.mpesa.allowed_ips' => ['127.0.0.1']]);
    postCallback(stkCallback($this->payment))->assertOk();
    expect(MpesaCallback::count())->toBe(1);
});

it('keeps balances running across payments', function () {
    $merchant = $this->payment->merchant;
    $second = Payment::factory()->for($merchant)->status(PaymentStatus::Pending)->create(['amount' => 500]);

    postCallback(stkCallback($this->payment));
    postCallback(stkCallback($second));

    expect(LedgerEntry::orderBy('id')->pluck('balance_after')->all())->toBe([1500, 2000]);
});
