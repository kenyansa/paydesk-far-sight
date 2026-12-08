<?php

use App\Models\AuditLog;
use App\Models\LedgerEntry;
use App\Models\Merchant;
use App\Models\Payment;
use App\Modules\Payments\Enums\LedgerEntryType;
use App\Modules\Payments\Enums\PaymentStatus;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * Guards on the Phase 1 schema: append-only tables, the uniqueness rules the
 * payment flow relies on, and enum CHECK constraints.
 */

it('refuses to update or delete ledger entries', function () {
    $payment = Payment::factory()->status(PaymentStatus::Success)->create();
    $entry = LedgerEntry::create([
        'merchant_id' => $payment->merchant_id,
        'payment_id' => $payment->id,
        'type' => LedgerEntryType::Credit,
        'amount' => $payment->amount,
        'balance_after' => $payment->amount,
    ]);

    expect(fn () => $entry->update(['amount' => 1]))->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class);
});

it('refuses to update or delete audit logs', function () {
    $log = AuditLog::create(['action' => 'test.created']);

    expect(fn () => $log->update(['action' => 'changed']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class);
});

it('allows an idempotency key once per merchant, but across merchants', function () {
    $merchant = Merchant::factory()->active()->create();
    Payment::factory()->for($merchant)->create(['idempotency_key' => 'key-1']);

    // Same key, different merchant: fine.
    Payment::factory()->create(['idempotency_key' => 'key-1']);

    // Same key, same merchant: rejected by the database.
    expect(fn () => Payment::factory()->for($merchant)->create(['idempotency_key' => 'key-1']))
        ->toThrow(QueryException::class);
});

it('credits a payment in the ledger at most once', function () {
    $payment = Payment::factory()->status(PaymentStatus::Success)->create();
    $credit = fn () => LedgerEntry::create([
        'merchant_id' => $payment->merchant_id,
        'payment_id' => $payment->id,
        'type' => LedgerEntryType::Credit,
        'amount' => $payment->amount,
        'balance_after' => $payment->amount,
    ]);

    $credit();
    expect($credit)->toThrow(QueryException::class);
});

it('rejects status values outside the enum', function () {
    $payment = Payment::factory()->create();

    expect(fn () => DB::table('payments')->where('id', $payment->id)->update(['status' => 'paid']))
        ->toThrow(QueryException::class);
});
