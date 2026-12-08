<?php

namespace Database\Seeders;

use App\Models\LedgerEntry;
use App\Models\Merchant;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Modules\Payments\Enums\LedgerEntryType;
use App\Modules\Payments\Enums\PaymentEventSource;
use App\Modules\Payments\Enums\PaymentStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Payments for the active merchant across every status, spread over the last
 * 14 days so the dashboard chart has data. For each payment it writes the
 * matching timeline events and, for success/reversed, ledger entries with a
 * correct running balance.
 *
 * This writes rows directly (seed data only). App code must change payments
 * through PaymentStateMachine.
 */
class PaymentSeeder extends Seeder
{
    /** How many payments to create per status. */
    private const COUNTS = [
        'success' => 24,
        'failed' => 4,
        'cancelled' => 3,
        'timeout' => 2,
        'reversed' => 1,
        'pending' => 1,
        'initiated' => 1,
    ];

    private int $balance = 0;

    public function run(): void
    {
        $merchant = Merchant::whereRelation('user', 'email', 'merchant@paydesk.test')->firstOrFail();

        // Build the list oldest-first so ledger balances accumulate in time order.
        $plan = [];
        foreach (self::COUNTS as $status => $count) {
            for ($i = 0; $i < $count; $i++) {
                $plan[] = PaymentStatus::from($status);
            }
        }
        shuffle($plan);

        $total = count($plan);
        foreach ($plan as $index => $status) {
            // Open payments are recent; the rest spread over 14 days.
            $createdAt = $status->isTerminal()
                ? now()->subDays(13)->addMinutes((int) (($index / $total) * 13 * 24 * 60))
                : now()->subSeconds(30);

            $this->seedPayment($merchant, $status, $createdAt, $index % 3 === 0);
        }
    }

    private function seedPayment(Merchant $merchant, PaymentStatus $status, Carbon $createdAt, bool $fromDemoPayer): void
    {
        $factory = Payment::factory()->for($merchant)->status($status);
        if ($fromDemoPayer) {
            $factory = $factory->state(['payer_phone' => UserSeeder::PAYER_PHONE]);
        }

        $payment = $factory->create(['created_at' => $createdAt, 'updated_at' => $createdAt]);
        if ($payment->paid_at) {
            $payment->forceFill(['paid_at' => $createdAt->copy()->addSeconds(25)])->save();
        }

        // Timeline: initiated → pending → outcome (→ reversed).
        $path = match ($status) {
            PaymentStatus::Initiated => [PaymentStatus::Initiated],
            PaymentStatus::Pending => [PaymentStatus::Initiated, PaymentStatus::Pending],
            PaymentStatus::Reversed => [PaymentStatus::Initiated, PaymentStatus::Pending, PaymentStatus::Success, PaymentStatus::Reversed],
            default => [PaymentStatus::Initiated, PaymentStatus::Pending, $status],
        };

        $from = null;
        foreach ($path as $step => $to) {
            PaymentEvent::create([
                'payment_id' => $payment->id,
                'from_status' => $from,
                'to_status' => $to,
                'source' => $this->sourceFor($to),
                'payload' => null,
            ])->forceFill(['created_at' => $createdAt->copy()->addSeconds($step * 10)])->saveQuietly();
            $from = $to;
        }

        if (in_array($status, [PaymentStatus::Success, PaymentStatus::Reversed], true)) {
            $this->ledger($payment, LedgerEntryType::Credit, $createdAt);
        }
        if ($status === PaymentStatus::Reversed) {
            $this->ledger($payment, LedgerEntryType::Reversal, $createdAt->copy()->addMinutes(30));
        }
    }

    private function sourceFor(PaymentStatus $to): PaymentEventSource
    {
        return match ($to) {
            PaymentStatus::Initiated, PaymentStatus::Pending => PaymentEventSource::Api,
            PaymentStatus::Timeout => PaymentEventSource::Sweeper,
            PaymentStatus::Reversed => PaymentEventSource::Admin,
            default => PaymentEventSource::Callback,
        };
    }

    /** Appends a ledger entry; a reversal subtracts the amount. */
    private function ledger(Payment $payment, LedgerEntryType $type, Carbon $at): void
    {
        $this->balance += $type === LedgerEntryType::Credit ? $payment->amount : -$payment->amount;

        $entry = new LedgerEntry([
            'merchant_id' => $payment->merchant_id,
            'payment_id' => $payment->id,
            'type' => $type,
            'amount' => $payment->amount,
            'balance_after' => $this->balance,
        ]);
        $entry->created_at = $at;
        $entry->save(); // insert only: the AppendOnly guard allows creating
    }
}
