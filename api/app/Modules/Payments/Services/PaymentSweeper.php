<?php

namespace App\Modules\Payments\Services;

use App\Models\Payment;
use App\Modules\Payments\Enums\PaymentEventSource;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Mpesa\MpesaClient;
use App\Modules\Payments\Mpesa\ResultCodes;
use App\Modules\Payments\Mpesa\StkQueryResult;
use Illuminate\Support\Facades\DB;

/**
 * Resolves pending payments whose STK prompt has expired (spec §3.2):
 * STK Query each one, then
 *   ResultCode known        → success | cancelled | failed (same mapping as callbacks)
 *   still processing        → timeout
 *   query error (network)   → left pending for a grace period, then timeout
 *
 * The query runs before any lock is taken; the payment is then re-checked
 * under lock, so a callback that arrived meanwhile wins.
 */
class PaymentSweeper
{
    public function __construct(
        private readonly MpesaClient $mpesa,
        private readonly PaymentStateMachine $states,
        private readonly PaymentNotifier $notifier,
    ) {}

    /** @return array<string, int> outcome counts, for the command's output */
    public function sweep(int $limit = 100): array
    {
        $counts = [];

        $due = Payment::query()
            ->where('status', PaymentStatus::Pending)
            ->where('expires_at', '<', now())
            ->orderBy('expires_at')
            ->limit($limit)
            ->get();

        foreach ($due as $payment) {
            $outcome = $this->resolve($payment);
            $counts[$outcome] = ($counts[$outcome] ?? 0) + 1;
        }

        return $counts;
    }

    private function resolve(Payment $payment): string
    {
        $result = $this->mpesa->stkQuery((string) $payment->checkout_request_id);
        $graceSeconds = (int) config('services.mpesa.sweep_error_grace_seconds', 300);

        [$to, $attributes] = match ($result->state) {
            StkQueryResult::COMPLETED => $this->fromResultCode($result),
            StkQueryResult::PROCESSING => [PaymentStatus::Timeout, ['failure_reason' => 'The payer did not complete the M-Pesa prompt in time.']],
            default => $payment->expires_at->addSeconds($graceSeconds)->isPast()
                ? [PaymentStatus::Timeout, ['failure_reason' => 'M-Pesa status could not be confirmed.']]
                : [null, []],
        };

        if ($to === null) {
            return 'retry_later';
        }

        $moved = DB::transaction(function () use ($payment, $to, $attributes, $result) {
            $locked = Payment::query()->lockForUpdate()->find($payment->id);
            if ($locked?->status !== PaymentStatus::Pending) {
                return false; // a callback got there first
            }

            $this->states->transition($locked, $to, PaymentEventSource::Sweeper, $attributes, [
                'query_state' => $result->state,
                'result_code' => $result->resultCode,
                'result_desc' => $result->resultDesc,
            ]);

            return true;
        });

        if (! $moved) {
            return 'skipped';
        }
        if ($to === PaymentStatus::Success) {
            $this->notifier->receipt($payment->refresh());
        }

        return $to->value;
    }

    /** STK Query gives no receipt number: a success here has mpesa_receipt = null. */
    private function fromResultCode(StkQueryResult $result): array
    {
        [$to, $reason] = ResultCodes::outcome((int) $result->resultCode, $result->resultDesc);

        return [$to, $to === PaymentStatus::Success
            ? ['result_code' => $result->resultCode, 'paid_at' => now()]
            : ['result_code' => $result->resultCode, 'failure_reason' => $reason]];
    }
}
