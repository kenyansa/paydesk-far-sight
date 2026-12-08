<?php

use App\Models\Merchant;
use App\Models\Payment;
use App\Models\User;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Http\PaymentCsv;
use App\Modules\Payments\Services\PaymentReversalService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/*
 * GET /payments/export, GET /admin/payments/export (CSV) and GET /ledger.
 */
beforeEach(function () {
    Mail::fake();
    $this->travelTo(Carbon::parse('2026-12-08 09:00:00', 'UTC'));
    $this->merchant = Merchant::factory()->active()->create(['business_name' => 'Kamau Academy']);
});

function csvRows(string $body): array
{
    return array_map(fn ($line) => str_getcsv($line, escape: ''), array_values(array_filter(explode("\n", $body))));
}

it('exports the merchant\'s own filtered payments as CSV', function () {
    actingAsMerchant($this->merchant);
    Payment::factory()->for($this->merchant)->status(PaymentStatus::Success)->create(['reference' => 'INV-1', 'amount' => 1500]);
    Payment::factory()->for($this->merchant)->status(PaymentStatus::Failed)->create(['reference' => 'INV-2']);
    Payment::factory()->status(PaymentStatus::Success)->create(['reference' => 'OTHER-MERCHANT']);

    $response = $this->get('/api/v1/payments/export?status=success')->assertOk();

    expect($response->headers->get('content-type'))->toContain('text/csv')
        ->and($response->headers->get('content-disposition'))->toContain('paydesk-payments-');
    $rows = csvRows($response->streamedContent());
    expect($rows[0])->toBe(['Created (EAT)', 'Reference', 'Payer phone', 'Amount (KES)', 'Status', 'M-Pesa receipt', 'Paid (EAT)', 'Description', 'Failure reason'])
        ->and($rows)->toHaveCount(2)
        ->and($rows[1][1])->toBe('INV-1')
        ->and($rows[1][3])->toBe('1500')
        ->and($rows[1][0])->toBe('2026-12-08 12:00'); // Nairobi time
});

it('neutralises spreadsheet formulas in text cells', function () {
    actingAsMerchant($this->merchant);
    Payment::factory()->for($this->merchant)->create(['reference' => '=HYPERLINK("http://x","y")', 'description' => '@SUM(A1)']);

    $row = csvRows($this->get('/api/v1/payments/export')->streamedContent())[1];

    expect($row[1])->toBe('\'=HYPERLINK("http://x","y")')
        ->and($row[7])->toBe("'@SUM(A1)");
    expect(PaymentCsv::cell(-5))->toBe(-5)->and(PaymentCsv::cell('INV-1'))->toBe('INV-1');
});

it('filters by Nairobi calendar day', function () {
    actingAsMerchant($this->merchant);
    Payment::factory()->for($this->merchant)->create(['reference' => 'EARLY-DEC-8', 'created_at' => '2026-12-07 22:00:00']); // 01:00 EAT Dec 8
    Payment::factory()->for($this->merchant)->create(['reference' => 'LATE-DEC-7', 'created_at' => '2026-12-07 20:00:00']);  // 23:00 EAT Dec 7

    $this->getJson('/api/v1/payments?from=2026-12-08&to=2026-12-08')
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.reference', 'EARLY-DEC-8');
});

it('exports every merchant with a merchant column for admins', function () {
    actingAsAdmin();
    Payment::factory()->for($this->merchant)->create(['reference' => 'A-1']);
    Payment::factory()->create(['reference' => 'B-1']);

    $rows = csvRows($this->get('/api/v1/admin/payments/export')->assertOk()->streamedContent());

    expect($rows[0][2])->toBe('Merchant')
        ->and($rows)->toHaveCount(3)
        ->and(collect($rows)->pluck(2)->contains('Kamau Academy'))->toBeTrue();
});

it('keeps exports behind the usual access rules', function () {
    actingAsMerchant(Merchant::factory()->create()); // draft: not active
    $this->get('/api/v1/payments/export')->assertForbidden();

    actingAsMerchant($this->merchant);
    $this->get('/api/v1/admin/payments/export')->assertForbidden();
});

it('shows the ledger with balance and totals, own entries only', function () {
    actingAsMerchant($this->merchant);
    $a = Payment::factory()->for($this->merchant)->status(PaymentStatus::Pending)->create(['amount' => 1000]);
    $b = Payment::factory()->for($this->merchant)->status(PaymentStatus::Pending)->create(['amount' => 400]);
    postCallback(stkCallback($a))->assertOk();
    postCallback(stkCallback($b))->assertOk();
    app(PaymentReversalService::class)
        ->reverse($b->fresh(), 'refund', User::factory()->admin()->create());
    $other = Payment::factory()->status(PaymentStatus::Pending)->create(['amount' => 9999]);
    postCallback(stkCallback($other))->assertOk();

    $this->getJson('/api/v1/ledger')
        ->assertOk()
        ->assertJsonPath('summary.balance', 1000)
        ->assertJsonPath('summary.credits', ['amount' => 1400, 'count' => 2])
        ->assertJsonPath('summary.reversals', ['amount' => 400, 'count' => 1])
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.type', 'reversal')
        ->assertJsonPath('data.0.amount', -400)
        ->assertJsonPath('data.0.balance_after', 1000)
        ->assertJsonPath('data.0.payment.reference', $b->reference)
        ->assertJsonPath('meta.total', 3);
});
