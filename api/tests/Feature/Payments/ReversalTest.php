<?php

use App\Models\AuditLog;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Mail\PaymentReversedMail;
use Illuminate\Support\Facades\Mail;

/*
 * POST /admin/payments/{id}/reverse: success → reversed + ledger reversal.
 */
beforeEach(function () {
    Mail::fake();
    // A real success: callback → state machine → ledger credit.
    $this->payment = Payment::factory()->status(PaymentStatus::Pending)->create(['amount' => 2500]);
    postCallback(stkCallback($this->payment))->assertOk();
});

it('reverses a successful payment: status, event, ledger, audit, email', function () {
    $admin = actingAsAdmin();

    $data = $this->postJson("/api/v1/admin/payments/{$this->payment->id}/reverse", ['reason' => 'Duplicate charge'])
        ->assertOk()
        ->assertJsonPath('data.status', 'reversed')
        ->json('data');

    expect(end($data['events']))->toMatchArray([
        'from_status' => 'success', 'to_status' => 'reversed', 'source' => 'admin', 'payload' => ['reason' => 'Duplicate charge'],
    ]);

    $entries = LedgerEntry::where('payment_id', $this->payment->id)->orderBy('id')->get();
    expect($entries->pluck('type.value')->all())->toBe(['credit', 'reversal'])
        ->and($entries[1]->amount)->toBe(-2500)
        ->and($entries[1]->balance_after)->toBe(0);

    $audit = AuditLog::where('action', 'payment.reversed')->sole();
    expect($audit->actor_id)->toBe($admin->id)
        ->and($audit->before)->toBe(['status' => 'success'])
        ->and($audit->after['reason'])->toBe('Duplicate charge');

    Mail::assertQueued(PaymentReversedMail::class, fn ($mail) => $mail->hasTo($this->payment->merchant->user->email)
        && $mail->reason === 'Duplicate charge');
});

it('reverses only once, and only successful payments', function () {
    actingAsAdmin();
    $url = "/api/v1/admin/payments/{$this->payment->id}/reverse";

    $this->postJson($url, ['reason' => 'first'])->assertOk();
    $this->postJson($url, ['reason' => 'again'])->assertStatus(409)->assertJsonPath('code', 'invalid_transition');

    $pending = Payment::factory()->status(PaymentStatus::Pending)->create();
    $this->postJson("/api/v1/admin/payments/{$pending->id}/reverse", ['reason' => 'x'])->assertStatus(409);

    expect(LedgerEntry::where('type', 'reversal')->count())->toBe(1);
    Mail::assertQueued(PaymentReversedMail::class, 1);
});

it('needs a reason', function () {
    actingAsAdmin();

    $this->postJson("/api/v1/admin/payments/{$this->payment->id}/reverse", ['reason' => ''])
        ->assertStatus(422)->assertJsonValidationErrors('reason');
    expect($this->payment->fresh()->status)->toBe(PaymentStatus::Success);
});

it('is admin only', function () {
    actingAsMerchant($this->payment->merchant);

    $this->postJson("/api/v1/admin/payments/{$this->payment->id}/reverse", ['reason' => 'mine'])->assertForbidden();
    expect($this->payment->fresh()->status)->toBe(PaymentStatus::Success);
});
