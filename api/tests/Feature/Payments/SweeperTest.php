<?php

use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Mpesa\StkQueryResult;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Mail;

/*
 * payments:sweep: pending payments past expires_at are resolved by STK Query.
 */
beforeEach(function () {
    Mail::fake();
    $this->expired = Payment::factory()->status(PaymentStatus::Pending)->create(['expires_at' => now()->subSeconds(5)]);
});

it('times out an expired payment whose outcome is still unknown', function () {
    $fresh = Payment::factory()->status(PaymentStatus::Pending)->create(['expires_at' => now()->addMinute()]);

    $this->artisan('payments:sweep')->expectsOutput('timeout: 1')->assertSuccessful();

    expect($this->expired->fresh())
        ->status->toBe(PaymentStatus::Timeout)
        ->failure_reason->toBe('The payer did not complete the M-Pesa prompt in time.');
    expect($this->expired->fresh()->events->last()->source->value)->toBe('sweeper');
    expect($fresh->fresh()->status)->toBe(PaymentStatus::Pending);
});

it('resolves to success (with a ledger credit) when the query says paid', function () {
    fakeMpesa()->queryResults[$this->expired->checkout_request_id] = StkQueryResult::completed(0, 'Processed');

    $this->artisan('payments:sweep')->assertSuccessful();

    expect($this->expired->fresh())->status->toBe(PaymentStatus::Success)->mpesa_receipt->toBeNull();
    expect(LedgerEntry::sole()->payment_id)->toBe($this->expired->id);
});

it('resolves to cancelled or failed with the callback mapping', function () {
    fakeMpesa()->queryResults[$this->expired->checkout_request_id] = StkQueryResult::completed(1032, 'Request cancelled by user');

    $this->artisan('payments:sweep');

    expect($this->expired->fresh()->status)->toBe(PaymentStatus::Cancelled);
});

it('keeps a payment pending through a grace period when the query errors', function () {
    fakeMpesa()->queryResults[$this->expired->checkout_request_id] = StkQueryResult::error('HTTP 503');

    $this->artisan('payments:sweep')->expectsOutput('retry_later: 1');
    expect($this->expired->fresh()->status)->toBe(PaymentStatus::Pending);

    $this->travel(301)->seconds();
    $this->artisan('payments:sweep');
    expect($this->expired->fresh())
        ->status->toBe(PaymentStatus::Timeout)
        ->failure_reason->toBe('M-Pesa status could not be confirmed.');
});

it('ignores a success callback that arrives after the timeout', function () {
    $this->artisan('payments:sweep');

    postCallback(stkCallback($this->expired))->assertOk();

    expect($this->expired->fresh()->status)->toBe(PaymentStatus::Timeout)
        ->and(LedgerEntry::count())->toBe(0);
});

it('is scheduled every minute', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e) => str_contains($e->command, 'payments:sweep'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('* * * * *');
});
