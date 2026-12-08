<?php

namespace App\Modules\Payments\Services;

use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Payments\Enums\PaymentEventSource;
use App\Modules\Payments\Enums\PaymentStatus as S;
use App\Support\ApiException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The only code that changes payments.status (CLAUDE.md):
 *
 *   initiated ──▶ pending ──▶ success ──▶ reversed
 *       │                 ├──▶ failed
 *       └──▶ failed       ├──▶ cancelled
 *   (push refused)        └──▶ timeout
 *
 * Terminal states never move, except success → reversed. Every change locks
 * the row, writes one payment_events row and one audit_logs row, and moves
 * the ledger (credit on success, reversal on reversed) in the same
 * transaction, so status and money can never disagree.
 */
class PaymentStateMachine
{
    /** @var array<string, list<S>> */
    private const TRANSITIONS = [
        'initiated' => [S::Pending, S::Failed],
        'pending' => [S::Success, S::Failed, S::Cancelled, S::Timeout],
        'success' => [S::Reversed],
        'failed' => [],
        'cancelled' => [],
        'timeout' => [],
        'reversed' => [],
    ];

    /** M-Pesa result fields the state machine may set along with the status. */
    private const ALLOWED_ATTRIBUTES = [
        'merchant_request_id', 'checkout_request_id', 'expires_at',
        'result_code', 'failure_reason', 'mpesa_receipt', 'paid_at',
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly LedgerService $ledger,
    ) {}

    public static function canTransition(S $from, S $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from->value], true);
    }

    /**
     * Record a newly created payment: the first timeline event (→ initiated)
     * and the payment.created audit row.
     *
     * @param  array<string, mixed>  $payload
     */
    public function recordCreated(Payment $payment, PaymentEventSource $source, ?User $actor, array $payload = []): void
    {
        PaymentEvent::create([
            'payment_id' => $payment->id,
            'from_status' => null,
            'to_status' => S::Initiated,
            'source' => $source,
            'payload' => $payload ?: null,
        ]);

        $this->audit->log('payment.created', $payment, after: [
            'status' => S::Initiated->value,
            'amount' => $payment->amount,
            'payer_phone' => $payment->payer_phone,
            'reference' => $payment->reference,
            'merchant_id' => $payment->merchant_id,
            ...$payload,
        ], actor: $actor);
    }

    /**
     * @param  array<string, mixed>  $attributes  any of ALLOWED_ATTRIBUTES
     * @param  array<string, mixed>  $payload  stored on the timeline event (and in the audit row)
     * @param  User|null  $actor  null for system sources (callback, sweeper, queue job)
     *
     * @throws ApiException invalid_transition (409)
     */
    public function transition(
        Payment $payment,
        S $to,
        PaymentEventSource $source,
        array $attributes = [],
        array $payload = [],
        ?User $actor = null,
    ): Payment {
        $unknown = array_diff(array_keys($attributes), self::ALLOWED_ATTRIBUTES);
        if ($unknown !== []) {
            throw new InvalidArgumentException('PaymentStateMachine cannot set: '.implode(', ', $unknown));
        }

        return DB::transaction(function () use ($payment, $to, $source, $attributes, $payload, $actor) {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->getKey());
            $from = $locked->status;

            if (! self::canTransition($from, $to)) {
                throw new ApiException(__('A payment cannot move from :from to :to.', ['from' => $from->value, 'to' => $to->value]), 'invalid_transition', 409);
            }

            $locked->forceFill(['status' => $to, ...$attributes])->save();

            PaymentEvent::create([
                'payment_id' => $locked->id,
                'from_status' => $from,
                'to_status' => $to,
                'source' => $source,
                'payload' => $payload ?: null,
            ]);

            if ($to === S::Success) {
                $this->ledger->credit($locked);
            } elseif ($to === S::Reversed) {
                $this->ledger->reverse($locked);
            }

            $this->audit->log("payment.{$to->value}", $locked,
                before: ['status' => $from->value],
                after: ['status' => $to->value, 'source' => $source->value, ...$this->auditable($attributes), ...$payload],
                actor: $actor,
                system: $actor === null,
            );

            $payment->setRawAttributes($locked->getAttributes(), true);

            return $payment;
        });
    }

    private function auditable(array $attributes): array
    {
        return array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format(DATE_ATOM) : $v, $attributes);
    }
}
