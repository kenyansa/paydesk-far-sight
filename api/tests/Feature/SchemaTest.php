<?php

use App\Models\AuditLog;
use App\Models\LedgerEntry;
use App\Models\Merchant;
use App\Models\OtpChallenge;
use App\Models\Payment;
use App\Models\User;
use App\Modules\Auth\Enums\OtpPurpose;
use App\Modules\Payments\Enums\LedgerEntryType;
use App\Modules\Payments\Enums\PaymentStatus;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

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

/* --- Schema hardening (approved after Phase 1) --- */

it('rejects payments with a zero or negative amount', function (int $amount) {
    expect(fn () => Payment::factory()->create(['amount' => $amount]))
        ->toThrow(QueryException::class, 'payments_amount_positive');
})->with([0, -100]);

it('gives each OTP challenge a random public id and hides the numeric id', function () {
    $challenge = OtpChallenge::create([
        'user_id' => User::factory()->create()->id,
        'code_hash' => Hash::make('123456'),
        'purpose' => OtpPurpose::Login,
        'expires_at' => now()->addMinutes(5),
    ]);

    expect(Str::isUuid($challenge->public_id, 4))->toBeTrue()
        ->and($challenge->toArray())->not->toHaveKeys(['id', 'code_hash'])
        ->and($challenge->getRouteKey())->toBe($challenge->public_id);
});

it('allows each phone number on only one account', function () {
    User::factory()->create(['phone' => '254711111111']);

    expect(fn () => User::factory()->payer()->create(['phone' => '254711111111']))
        ->toThrow(QueryException::class);
});

/*
 * These bypass Eloquent (and so the AppendOnly trait) on purpose: the
 * database triggers must block raw queries too.
 */
it('blocks raw UPDATE and DELETE on append-only tables', function (string $table, string $op) {
    $payment = Payment::factory()->status(PaymentStatus::Success)->create();
    $id = match ($table) {
        'audit_logs' => AuditLog::create(['action' => 'test.created'])->id,
        'ledger_entries' => LedgerEntry::create([
            'merchant_id' => $payment->merchant_id,
            'payment_id' => $payment->id,
            'type' => LedgerEntryType::Credit,
            'amount' => $payment->amount,
            'balance_after' => $payment->amount,
        ])->id,
    };

    $query = DB::table($table)->where('id', $id);
    $run = $op === 'update'
        ? fn () => $query->update(['created_at' => now()])
        : fn () => $query->delete();

    expect($run)->toThrow(QueryException::class, "{$table} is append-only");
})->with(['audit_logs', 'ledger_entries'])->with(['update', 'delete']);

it('refuses to delete a user who has audit history', function () {
    $user = User::factory()->create();
    AuditLog::create(['action' => 'auth.login', 'actor_id' => $user->id]);

    expect(fn () => $user->delete())->toThrow(QueryException::class);
});
