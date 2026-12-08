<?php

use App\Models\Merchant;
use App\Models\Payment;
use App\Modules\Merchants\Enums\MerchantStatus;
use App\Modules\Payments\Enums\PaymentStatus;
use Illuminate\Support\Carbon;

/*
 * GET /dashboard/summary: KPI totals, success rate, counts, 14-day series.
 */
beforeEach(function () {
    // 2026-12-08 10:00 Nairobi = 07:00 UTC.
    $this->travelTo(Carbon::parse('2026-12-08 07:00:00', 'UTC'));
    $this->merchant = actingAsMerchant(Merchant::factory()->active()->create());
});

function paid(Merchant $merchant, int $amount, string $paidAtUtc): Payment
{
    return Payment::factory()->for($merchant)->status(PaymentStatus::Success)
        ->create(['amount' => $amount, 'paid_at' => $paidAtUtc, 'created_at' => $paidAtUtc]);
}

it('sums collections by Nairobi day and fills the 14-day series', function () {
    paid($this->merchant, 1000, '2026-12-08 06:00:00');   // today 09:00 local
    paid($this->merchant, 500, '2026-12-07 22:30:00');    // today 01:30 local (still yesterday in UTC)
    paid($this->merchant, 200, '2026-12-07 20:00:00');    // yesterday 23:00 local
    paid($this->merchant, 300, '2026-11-20 12:00:00');    // 18 days ago: 30-day total only
    Payment::factory()->for($this->merchant)->status(PaymentStatus::Reversed)->create(['amount' => 999]);
    Payment::factory()->for(Merchant::factory()->active())->status(PaymentStatus::Success)->create(['amount' => 5000]);

    $data = $this->getJson('/api/v1/dashboard/summary')->assertOk()->json('data');

    expect($data['totals']['today'])->toBe(['amount' => 1500, 'count' => 2])
        ->and($data['totals']['last_7_days'])->toBe(['amount' => 1700, 'count' => 3])
        ->and($data['totals']['last_30_days'])->toBe(['amount' => 2000, 'count' => 4])
        ->and($data['daily'])->toHaveCount(14)
        ->and($data['daily'][0]['date'])->toBe('2026-11-25')
        ->and($data['daily'][13])->toBe(['date' => '2026-12-08', 'amount' => 1500, 'count' => 2])
        ->and($data['daily'][12])->toBe(['date' => '2026-12-07', 'amount' => 200, 'count' => 1])
        ->and($data['daily'][5]['amount'])->toBe(0);
});

it('reports the success rate, status counts, open payments and recent list', function () {
    Payment::factory()->for($this->merchant)->status(PaymentStatus::Success)->count(3)->create();
    Payment::factory()->for($this->merchant)->status(PaymentStatus::Failed)->create();
    Payment::factory()->for($this->merchant)->status(PaymentStatus::Pending)->count(2)->create();

    $data = $this->getJson('/api/v1/dashboard/summary')->json('data');

    expect($data['success_rate'])->toBe(75)
        ->and($data['status_counts']['pending'])->toBe(2)
        ->and($data['status_counts']['timeout'])->toBe(0)
        ->and($data['open_count'])->toBe(2)
        ->and($data['recent'])->toHaveCount(5);
});

it('has no success rate before any payment is decided', function () {
    expect($this->getJson('/api/v1/dashboard/summary')->json('data.success_rate'))->toBeNull();
});

it('is only for active merchants', function () {
    actingAsMerchant(Merchant::factory()->status(MerchantStatus::UnderReview)->create());

    $this->getJson('/api/v1/dashboard/summary')->assertForbidden()->assertJsonPath('code', 'merchant_not_active');
});
