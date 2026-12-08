<?php

namespace App\Modules\Payments\Jobs;

use App\Models\MpesaCallback;
use App\Models\Payment;
use App\Modules\Payments\Enums\PaymentEventSource;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Mpesa\ResultCodes;
use App\Modules\Payments\Services\PaymentNotifier;
use App\Modules\Payments\Services\PaymentStateMachine;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Second half of callback handling (spec §3.2). Runs in one DB transaction:
 *
 *   1. lock the callback row; stop if it was already processed;
 *   2. lock the payment (SELECT … FOR UPDATE) by CheckoutRequestID;
 *   3. a payment already in a final state → duplicate, ignored;
 *   4. otherwise map ResultCode → success | cancelled | failed through
 *      PaymentStateMachine (which also credits the ledger on success);
 *   5. mark the callback processed, or record why it could not be applied.
 *
 * Problems (unknown payment, duplicate receipt, amount mismatch) are written
 * to the callback row / timeline for reconciliation; they never throw.
 */
class ProcessMpesaCallback implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $callbackId) {}

    public function handle(PaymentStateMachine $states, PaymentNotifier $notifier): void
    {
        DB::transaction(function () use ($states, $notifier) {
            $callback = MpesaCallback::query()->lockForUpdate()->find($this->callbackId);
            if ($callback === null || $callback->processed_at !== null) {
                return;
            }

            $callback->forceFill([
                'processed_at' => now(),
                'processing_error' => $this->apply($callback, $states, $notifier),
            ])->save();
        });
    }

    /** @return string|null why the callback was not applied, or null if it was */
    private function apply(MpesaCallback $callback, PaymentStateMachine $states, PaymentNotifier $notifier): ?string
    {
        if ($callback->checkout_request_id === null || $callback->result_code === null) {
            return 'malformed: no CheckoutRequestID or ResultCode';
        }

        $payment = Payment::query()
            ->where('checkout_request_id', $callback->checkout_request_id)
            ->lockForUpdate()
            ->first();

        if ($payment === null) {
            return 'unknown_checkout_request_id';
        }
        if ($payment->status->isTerminal()) {
            return "ignored: payment already {$payment->status->value}";
        }
        if ($payment->status !== PaymentStatus::Pending) {
            return "ignored: payment is {$payment->status->value}";
        }

        $stk = $callback->payload['Body']['stkCallback'] ?? [];
        $meta = self::metadata($stk);
        [$to, $reason] = ResultCodes::outcome($callback->result_code, $stk['ResultDesc'] ?? null);

        $attributes = ['result_code' => $callback->result_code];
        $event = [
            'callback_id' => $callback->id,
            'result_code' => $callback->result_code,
            'result_desc' => $stk['ResultDesc'] ?? null,
        ];

        if ($to === PaymentStatus::Success) {
            $attributes['mpesa_receipt'] = $meta['MpesaReceiptNumber'] ?? null;
            $attributes['paid_at'] = self::transactionDate($meta['TransactionDate'] ?? null);
            $event += [
                'receipt' => $attributes['mpesa_receipt'],
                'amount' => $meta['Amount'] ?? null,
                'phone' => $meta['PhoneNumber'] ?? null,
            ];
            // Still a success: reconciliation flags it as amount_mismatch.
            if (isset($meta['Amount']) && (int) $meta['Amount'] !== $payment->amount) {
                $event['amount_mismatch'] = ['expected' => $payment->amount, 'received' => (int) $meta['Amount']];
            }
        } else {
            $attributes['failure_reason'] = $reason;
        }

        try {
            // Savepoint: a duplicate receipt must not abort the outer transaction.
            DB::transaction(fn () => $states->transition($payment, $to, PaymentEventSource::Callback, $attributes, $event));
        } catch (UniqueConstraintViolationException) {
            return 'duplicate_receipt: '.$attributes['mpesa_receipt'];
        }

        if ($to === PaymentStatus::Success) {
            $notifier->receipt($payment);
        }

        return null;
    }

    /** CallbackMetadata.Item [{Name, Value}, …] → [Name => Value]. */
    private static function metadata(array $stk): array
    {
        $items = $stk['CallbackMetadata']['Item'] ?? [];

        return collect(is_array($items) ? $items : [])
            ->filter(fn ($item) => is_array($item) && isset($item['Name']))
            ->mapWithKeys(fn ($item) => [$item['Name'] => $item['Value'] ?? null])
            ->all();
    }

    /** Daraja sends YmdHis in Kenyan time (e.g. 20261208143005). */
    private static function transactionDate(mixed $value): Carbon
    {
        $date = is_numeric($value) ? Carbon::createFromFormat('YmdHis', (string) $value, 'Africa/Nairobi') : null;

        return $date ? $date->utc() : now();
    }
}
