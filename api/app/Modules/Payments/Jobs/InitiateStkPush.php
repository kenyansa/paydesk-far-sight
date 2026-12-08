<?php

namespace App\Modules\Payments\Jobs;

use App\Models\Payment;
use App\Modules\Payments\Enums\PaymentEventSource;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Mpesa\MpesaClient;
use App\Modules\Payments\Mpesa\MpesaRejectedException;
use App\Modules\Payments\Mpesa\StkPushRequest;
use App\Modules\Payments\Services\PaymentStateMachine;
use App\Support\ApiException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Sends the STK Push for a new payment (spec §3.2):
 *   accepted          → pending, with request ids and expires_at = now + 2 min
 *   refused           → failed, with Safaricom's reason (no retry)
 *   M-Pesa unreachable → retried with backoff; after the last try → failed
 *
 * The HTTP call happens outside any DB transaction (no locks held while
 * waiting on Safaricom). Unique per payment, and a no-op unless the payment
 * is still `initiated`, so a duplicate job never sends a second prompt.
 */
class InitiateStkPush implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> seconds between attempts */
    public array $backoff = [5, 15];

    public function __construct(public readonly int $paymentId) {}

    public function uniqueId(): string
    {
        return (string) $this->paymentId;
    }

    public function handle(MpesaClient $mpesa, PaymentStateMachine $states): void
    {
        $payment = Payment::find($this->paymentId);
        if ($payment === null || $payment->status !== PaymentStatus::Initiated) {
            return;
        }

        try {
            $result = $mpesa->stkPush(new StkPushRequest(
                $payment->amount, $payment->payer_phone, $payment->reference, $payment->description,
            ));
        } catch (MpesaRejectedException $e) {
            $this->markFailed($payment, $states, $e->getMessage(), 'rejected');

            return;
        }
        // MpesaUnavailableException propagates: the queue retries the job.

        $this->move($payment, $states, PaymentStatus::Pending, [
            'merchant_request_id' => $result->merchantRequestId,
            'checkout_request_id' => $result->checkoutRequestId,
            'expires_at' => now()->addSeconds((int) config('services.mpesa.stk_expiry_seconds')),
        ], ['customer_message' => $result->customerMessage]);
    }

    /** Called by the queue after the last attempt failed. */
    public function failed(?Throwable $e): void
    {
        $payment = Payment::find($this->paymentId);
        if ($payment !== null) {
            $this->markFailed($payment, app(PaymentStateMachine::class), 'M-Pesa could not be reached. Please try again.', 'unavailable');
        }
    }

    private function markFailed(Payment $payment, PaymentStateMachine $states, string $reason, string $kind): void
    {
        $this->move($payment, $states, PaymentStatus::Failed, [
            'failure_reason' => mb_substr($reason, 0, 255),
        ], ['stk_push' => $kind]);
    }

    /** Transition unless something else already moved the payment on. */
    private function move(Payment $payment, PaymentStateMachine $states, PaymentStatus $to, array $attributes, array $payload): void
    {
        try {
            $states->transition($payment, $to, PaymentEventSource::Api, $attributes, $payload);
        } catch (ApiException $e) {
            if ($e->errorCode !== 'invalid_transition') {
                throw $e;
            }
        }
    }
}
