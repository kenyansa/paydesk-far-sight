<?php

use App\Models\AuditLog;
use App\Models\LedgerEntry;
use App\Models\Merchant;
use App\Models\Payment;
use App\Models\ReconciliationItem;
use App\Models\ReconciliationRun;
use App\Modules\Payments\Enums\PaymentEventSource;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Services\PaymentStateMachine;
use App\Modules\Reconciliation\Services\ReconciliationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/*
 * Reconciliation (spec §3.3): the five mismatch types, clean runs, the API,
 * resolving items, and the nightly command. Mismatches are produced through
 * the real callback endpoint, sweeper path and state machine where possible.
 */
beforeEach(function () {
    Mail::fake();
    // 2026-12-08 12:00 in Nairobi.
    $this->travelTo(Carbon::parse('2026-12-08 09:00:00', 'UTC'));
});

function pendingPayment(array $attributes = []): Payment
{
    return Payment::factory()->status(PaymentStatus::Pending)->create($attributes);
}

/** Run for Nairobi today and return [run, items keyed by type]. */
function reconcileToday(): array
{
    $run = app(ReconciliationService::class)->run('2026-12-08', '2026-12-08', null);

    return [$run->fresh(), ReconciliationItem::where('run_id', $run->id)->get()->groupBy(fn ($i) => $i->type->value)];
}

function states(): PaymentStateMachine
{
    return app(PaymentStateMachine::class);
}

it('finds nothing when payments, callbacks and the ledger agree', function () {
    postCallback(stkCallback(pendingPayment(['amount' => 1500])))->assertOk();
    postCallback(stkCallback(pendingPayment(['amount' => 200])))->assertOk();
    postCallback(stkCallback(pendingPayment(), 1032))->assertOk();       // cancelled
    pendingPayment(['expires_at' => now()->addMinute()]);                 // still inside its prompt window

    [$run, $items] = reconcileToday();

    expect($run->status->value)->toBe('completed')
        ->and($run->total_checked)->toBe(4)
        ->and($run->total_mismatches)->toBe(0)
        ->and($items)->toBeEmpty();
});

it('1. flags a success callback for a payment that is not success, and an orphan callback', function () {
    $late = pendingPayment();
    // The sweeper gave up first, then M-Pesa's success callback arrived.
    states()->transition($late, PaymentStatus::Timeout, PaymentEventSource::Sweeper, ['failure_reason' => 'No answer']);
    postCallback(stkCallback($late, 0, ['MpesaReceiptNumber' => 'SKXLATE001']))->assertOk();

    // A success callback for a checkout PayDesk never created.
    $ghost = Payment::factory()->status(PaymentStatus::Pending)->make(['checkout_request_id' => 'ws_CO_UNKNOWN']);
    postCallback(stkCallback($ghost, 0, ['MpesaReceiptNumber' => 'SKXGHOST01']))->assertOk();

    [, $items] = reconcileToday();
    $found = $items['callback_success_payment_not_success'];

    expect($found)->toHaveCount(2);
    $forLate = $found->firstWhere('payment_id', $late->id);
    expect($forLate->details)->toMatchArray(['payment_status' => 'timeout', 'receipt' => 'SKXLATE001', 'reason' => 'payment_not_success'])
        ->and($forLate->callback_id)->not->toBeNull();
    expect($found->firstWhere('payment_id', null)->details)
        ->toMatchArray(['reason' => 'no_matching_payment', 'checkout_request_id' => 'ws_CO_UNKNOWN', 'receipt' => 'SKXGHOST01']);
    expect($late->fresh()->status)->toBe(PaymentStatus::Timeout); // reported, never changed
});

it('2. flags a successful payment with no success callback, saying who settled it', function () {
    $payment = pendingPayment();
    states()->transition($payment, PaymentStatus::Success, PaymentEventSource::Sweeper, ['result_code' => 0, 'paid_at' => now()]);

    [, $items] = reconcileToday();

    expect($items->keys()->all())->toBe(['payment_success_no_callback'])
        ->and($items['payment_success_no_callback']->sole()->payment_id)->toBe($payment->id)
        ->and($items['payment_success_no_callback']->sole()->details)->toMatchArray(['settled_by' => 'sweeper', 'payment_status' => 'success']);
});

it('3. flags amounts that differ between payment and callback', function () {
    $payment = pendingPayment(['amount' => 1500]);
    postCallback(stkCallback($payment, 0, ['Amount' => 1000]))->assertOk(); // still settles as success

    [, $items] = reconcileToday();

    expect($items->keys()->all())->toBe(['amount_mismatch'])
        ->and($items['amount_mismatch']->sole()->details)->toEqual(['source' => 'callback', 'expected' => 1500, 'actual' => 1000]);
});

it('3. flags a missing ledger credit and a missing ledger reversal', function () {
    // Fixtures that bypass the state machine: success / reversed with no ledger rows.
    $paid = Payment::factory()->status(PaymentStatus::Success)->create(['amount' => 700]);
    $reversed = Payment::factory()->status(PaymentStatus::Reversed)->create(['amount' => 300]);

    [, $items] = reconcileToday();
    $amounts = $items['amount_mismatch'];

    expect($amounts)->toHaveCount(3)
        ->and($amounts->where('payment_id', $paid->id)->sole()->details)->toEqual(['source' => 'ledger_credit', 'expected' => 700])
        ->and($amounts->where('payment_id', $reversed->id)->pluck('details.source')->sort()->values()->all())
        ->toBe(['ledger_credit', 'ledger_reversal']);
});

it('3. passes a reversed payment whose ledger credit and reversal are both right', function () {
    $payment = pendingPayment(['amount' => 900]);
    postCallback(stkCallback($payment))->assertOk();
    states()->transition($payment->fresh(), PaymentStatus::Reversed, PaymentEventSource::Admin, payload: ['reason' => 'test']);

    expect(LedgerEntry::where('payment_id', $payment->id)->pluck('amount')->all())->toBe([900, -900]);
    [$run] = reconcileToday();
    expect($run->total_mismatches)->toBe(0);
});

it('4. flags one receipt number used on two checkouts', function () {
    $first = pendingPayment();
    postCallback(stkCallback($first, 0, ['MpesaReceiptNumber' => 'SKXDUP0001']))->assertOk();
    $second = pendingPayment();
    postCallback(stkCallback($second, 0, ['MpesaReceiptNumber' => 'SKXDUP0001']))->assertOk();

    expect($second->fresh()->status)->toBe(PaymentStatus::Pending); // the unique index refused it

    [, $items] = reconcileToday();
    $dup = $items['duplicate_receipt']->sole();

    expect($dup->payment_id)->toBe($second->id)
        ->and($dup->details['receipt'])->toBe('SKXDUP0001')
        ->and($dup->details['held_by_payment_id'])->toBe($first->id)
        ->and($dup->details['payment_ids'])->toBe([$first->id, $second->id])
        ->and($dup->details['checkout_request_ids'])->toHaveCount(2);
    // M-Pesa also says the second one was paid: that is a type 1 finding too.
    expect($items['callback_success_payment_not_success']->sole()->payment_id)->toBe($second->id);
});

it('5. flags payments stuck past expiry plus the grace period', function () {
    $stuck = pendingPayment(['expires_at' => now()->subMinutes(10)]);
    $neverSent = Payment::factory()->create(['created_at' => now()->subMinutes(30)]); // initiated, no expiry
    pendingPayment(['expires_at' => now()->subMinute()]); // the sweeper still has time

    [, $items] = reconcileToday();

    expect($items->keys()->all())->toBe(['stuck_pending'])
        ->and($items['stuck_pending']->pluck('payment_id')->sort()->values()->all())->toBe([$stuck->id, $neverSent->id])
        ->and($items['stuck_pending']->firstWhere('payment_id', $stuck->id)->details['minutes_overdue'])->toBe(10);
});

it('checks Nairobi calendar days, including callbacks that arrive after midnight', function () {
    // Dec 8 01:00 EAT = Dec 7 22:00 UTC: inside the Dec 8 run.
    $early = Payment::factory()->status(PaymentStatus::Success)->create(['created_at' => '2026-12-07 22:00:00']);
    // Dec 7 23:00 EAT = Dec 7 20:00 UTC: outside.
    Payment::factory()->status(PaymentStatus::Success)->create(['created_at' => '2026-12-07 20:00:00']);

    [$run, $items] = reconcileToday();

    expect($run->total_checked)->toBe(1)
        ->and($items->flatten()->pluck('payment_id')->unique()->values()->all())->toBe([$early->id]);
});

it('runs from the API, lists runs, filters items and resolves with a note (audited)', function () {
    $admin = actingAsAdmin();
    pendingPayment(['expires_at' => now()->subMinutes(10)]);
    postCallback(stkCallback(pendingPayment()))->assertOk();

    $run = $this->postJson('/api/v1/admin/reconciliation/runs', ['from' => '2026-12-08', 'to' => '2026-12-08'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.total_checked', 2)
        ->assertJsonPath('data.total_mismatches', 1)
        ->assertJsonPath('data.matched', 1)
        ->assertJsonPath('data.open_count', 1)
        ->assertJsonPath('data.by_type.stuck_pending', 1)
        ->assertJsonPath('data.run_by.id', $admin->id)
        ->json('data');

    $itemId = $run['items'][0]['id'];
    expect($run['items'][0]['payment']['status'])->toBe('pending');

    $this->getJson('/api/v1/admin/reconciliation/runs')->assertOk()->assertJsonPath('data.0.id', $run['id']);

    $this->postJson("/api/v1/admin/reconciliation/items/{$itemId}/resolve", [])->assertStatus(422);
    $this->postJson("/api/v1/admin/reconciliation/items/{$itemId}/resolve", ['note' => 'Payer confirmed no payment; sweeper backlog.'])
        ->assertOk()
        ->assertJsonPath('data.resolution_note', 'Payer confirmed no payment; sweeper backlog.')
        ->assertJsonPath('data.resolved_by.id', $admin->id);
    $this->postJson("/api/v1/admin/reconciliation/items/{$itemId}/resolve", ['note' => 'again'])
        ->assertStatus(409)->assertJsonPath('code', 'already_resolved');

    $this->getJson("/api/v1/admin/reconciliation/runs/{$run['id']}?status=open")->assertJsonCount(0, 'data.items');
    $this->getJson("/api/v1/admin/reconciliation/runs/{$run['id']}?status=resolved")->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.open_count', 0);

    expect(AuditLog::where('action', 'reconciliation.run')->sole()->actor_id)->toBe($admin->id);
    $resolved = AuditLog::where('action', 'reconciliation.item_resolved')->sole();
    expect($resolved->actor_id)->toBe($admin->id)->and($resolved->after['note'])->toContain('sweeper backlog');
});

it('validates the date range', function () {
    actingAsAdmin();

    $this->postJson('/api/v1/admin/reconciliation/runs', ['from' => '2026-12-09', 'to' => '2026-12-09'])
        ->assertStatus(422)->assertJsonValidationErrors('from');
    $this->postJson('/api/v1/admin/reconciliation/runs', ['from' => '2026-12-08', 'to' => '2026-12-01'])
        ->assertStatus(422)->assertJsonValidationErrors('to');
    $this->postJson('/api/v1/admin/reconciliation/runs', ['from' => '2026-01-01', 'to' => '2026-12-08'])
        ->assertStatus(422)->assertJsonPath('code', 'validation_error')->assertJsonValidationErrors('to');
    expect(ReconciliationRun::count())->toBe(0);
});

it('is admin only', function () {
    actingAsMerchant(Merchant::factory()->active()->create());

    $this->getJson('/api/v1/admin/reconciliation/runs')->assertForbidden();
    $this->postJson('/api/v1/admin/reconciliation/runs', ['from' => '2026-12-08', 'to' => '2026-12-08'])->assertForbidden();
});

it('runs nightly for yesterday with no actor', function () {
    Payment::factory()->status(PaymentStatus::Success)->create(['created_at' => '2026-12-07 09:00:00']);

    $this->artisan('reconciliation:run')->assertSuccessful()
        ->expectsOutputToContain('2026-12-07 to 2026-12-07');

    $run = ReconciliationRun::sole();
    expect($run->run_by)->toBeNull()
        ->and($run->total_checked)->toBe(1)
        ->and(AuditLog::where('action', 'reconciliation.run')->sole()->actor_id)->toBeNull();
});
