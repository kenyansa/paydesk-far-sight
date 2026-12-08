<?php

namespace App\Modules\Payments\Services;

use App\Models\Payment;
use App\Models\User;
use App\Modules\Payments\Enums\PaymentEventSource;
use App\Modules\Payments\Enums\PaymentStatus;
use Illuminate\Support\Facades\DB;

/**
 * Admin reversal of a successful payment (spec 3.2: success → reversed).
 *
 * Everything happens through PaymentStateMachine in one transaction: the
 * status change, the timeline event (source admin), the audit row with the
 * admin and reason, and the ledger reversal (-amount). The state machine
 * refuses anything but success (409 invalid_transition), and the unique
 * (payment_id, type) ledger index means a payment can be reversed only once.
 * The merchant is emailed after the transaction commits.
 */
class PaymentReversalService
{
    public function __construct(
        private readonly PaymentStateMachine $states,
        private readonly PaymentNotifier $notifier,
    ) {}

    public function reverse(Payment $payment, string $reason, User $admin): Payment
    {
        return DB::transaction(function () use ($payment, $reason, $admin) {
            $this->states->transition(
                $payment,
                PaymentStatus::Reversed,
                PaymentEventSource::Admin,
                payload: ['reason' => $reason],
                actor: $admin,
            );

            $this->notifier->reversed($payment, $reason);

            return $payment;
        });
    }
}
