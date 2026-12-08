<?php

use App\Models\AuditLog;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\User;
use App\Modules\Payments\Enums\PaymentEventSource;
use App\Modules\Payments\Enums\PaymentStatus as S;
use App\Modules\Payments\Services\PaymentStateMachine;
use App\Support\ApiException;

/*
 * Payment state machine (CLAUDE.md, plus the approved initiated → failed).
 */
$allowed = [
    ['initiated', 'pending'], ['initiated', 'failed'],
    ['pending', 'success'], ['pending', 'failed'], ['pending', 'cancelled'], ['pending', 'timeout'],
    ['success', 'reversed'],
];

it('allows exactly the documented transitions', function () use ($allowed) {
    foreach (S::cases() as $from) {
        foreach (S::cases() as $to) {
            expect(PaymentStateMachine::canTransition($from, $to))
                ->toBe(in_array([$from->value, $to->value], $allowed, true), "{$from->value} → {$to->value}");
        }
    }
});

it('never moves a terminal payment backwards', function (S $terminal) {
    $payment = Payment::factory()->status($terminal)->create();

    foreach ([S::Pending, S::Initiated, S::Success] as $to) {
        if ($to === $terminal) {
            continue;
        }
        expect(fn () => app(PaymentStateMachine::class)->transition($payment, $to, PaymentEventSource::Admin))
            ->toThrow(fn (ApiException $e) => expect($e->errorCode)->toBe('invalid_transition'));
    }

    expect($payment->fresh()->status)->toBe($terminal);
})->with([S::Failed, S::Cancelled, S::Timeout, S::Reversed]);

it('writes a timeline event and an audit row on every change', function () {
    $payment = Payment::factory()->status(S::Pending)->create();

    app(PaymentStateMachine::class)->transition($payment, S::Timeout, PaymentEventSource::Sweeper, ['failure_reason' => 'x']);

    expect($payment->events()->count())->toBe(1);
    $log = AuditLog::where('action', 'payment.timeout')->sole();
    expect($log->before)->toBe(['status' => 'pending'])
        ->and($log->after['source'])->toBe('sweeper');
});

it('writes a reversal ledger entry on success → reversed', function () {
    $payment = Payment::factory()->status(S::Pending)->create(['amount' => 800]);
    $states = app(PaymentStateMachine::class);

    $states->transition($payment, S::Success, PaymentEventSource::Callback);
    $states->transition($payment, S::Reversed, PaymentEventSource::Admin, actor: User::factory()->admin()->create());

    expect(LedgerEntry::orderBy('id')->get()->map(fn ($e) => [$e->type->value, $e->amount, $e->balance_after])->all())
        ->toBe([['credit', 800, 800], ['reversal', -800, 0]]);
});

it('only sets M-Pesa result fields along with the status', function () {
    $payment = Payment::factory()->status(S::Pending)->create();

    expect(fn () => app(PaymentStateMachine::class)->transition($payment, S::Failed, PaymentEventSource::Api, ['amount' => 1]))
        ->toThrow(InvalidArgumentException::class);
});

it('keeps status and result fields out of mass assignment', function () {
    $payment = Payment::factory()->create();
    $payment->fill(['status' => 'success', 'mpesa_receipt' => 'X', 'reference' => 'NEW']);

    expect($payment->status)->toBe(S::Initiated)
        ->and($payment->mpesa_receipt)->toBeNull()
        ->and($payment->reference)->toBe('NEW');
});
