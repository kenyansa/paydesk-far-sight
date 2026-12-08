<?php

namespace App\Modules\Payments\Services;

use App\Models\Merchant;
use App\Models\Payment;
use App\Models\User;
use App\Modules\Payments\Enums\PaymentChannel;
use App\Modules\Payments\Enums\PaymentEventSource;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Jobs\InitiateStkPush;
use App\Support\ApiException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Creates payments (merchant requests, payer-initiated payments and retries)
 * with idempotency (CLAUDE.md):
 *
 *   - the Idempotency-Key is unique per merchant (DB unique index);
 *   - the same key with the same body returns the original payment
 *     (in its current state) instead of creating a new one;
 *   - the same key with a different body is a 409 idempotency_conflict.
 *
 * "Same body" compares the stored request fields: amount, payer_phone,
 * reference, description. Two simultaneous requests with one key race on the
 * unique index; the loser re-reads and replays the winner's payment.
 */
class PaymentService
{
    public function __construct(private readonly PaymentStateMachine $states) {}

    /**
     * @param  array{amount: int, payer_phone: string, reference: string, description?: string|null}  $data
     * @param  array<string, mixed>  $eventPayload  extra detail for the first timeline event (e.g. retry_of)
     * @return array{0: Payment, 1: bool} the payment, and whether it was replayed
     */
    public function create(Merchant $merchant, array $data, string $idempotencyKey, User $actor, array $eventPayload = []): array
    {
        $data = self::normalise($data);

        if ($existing = $this->findByKey($merchant, $idempotencyKey)) {
            return [$this->replay($existing, $data), true];
        }

        try {
            $payment = DB::transaction(function () use ($merchant, $data, $idempotencyKey, $actor, $eventPayload) {
                $payment = $merchant->payments()->create([
                    ...$data,
                    'channel' => PaymentChannel::Mpesa,
                    'idempotency_key' => $idempotencyKey,
                ]);
                $payment->refresh(); // status from the column default (initiated)

                $this->states->recordCreated($payment, PaymentEventSource::Api, $actor, $eventPayload);

                InitiateStkPush::dispatch($payment->id)->afterCommit();

                return $payment;
            });
        } catch (UniqueConstraintViolationException) {
            // Lost the race to a concurrent request with the same key.
            return [$this->replay($this->findByKey($merchant, $idempotencyKey), $data), true];
        }

        return [$payment, false];
    }

    /**
     * A new STK Push for a failed or timed-out payment. Terminal payments
     * never move, so this is a new payment with the same details, linked to
     * the original in its first timeline event and audit row.
     *
     * @return array{0: Payment, 1: bool}
     */
    public function retry(Payment $original, string $idempotencyKey, User $actor): array
    {
        if (! in_array($original->status, [PaymentStatus::Failed, PaymentStatus::Timeout], true)) {
            throw new ApiException(__('Only failed or timed-out payments can be retried.'), 'payment_not_retryable', 409);
        }

        return $this->create($original->merchant, [
            'amount' => $original->amount,
            'payer_phone' => $original->payer_phone,
            'reference' => $original->reference,
            'description' => $original->description,
        ], $idempotencyKey, $actor, ['retry_of' => $original->id]);
    }

    /** Protected so tests can simulate losing the race to a concurrent request. */
    protected function findByKey(Merchant $merchant, string $key): ?Payment
    {
        return $merchant->payments()->where('idempotency_key', $key)->first();
    }

    /** Same key: same body → the original payment; different body → 409. */
    private function replay(Payment $existing, array $data): Payment
    {
        $stored = self::normalise($existing->only(['amount', 'payer_phone', 'reference', 'description']));

        if ($stored !== $data) {
            throw new ApiException(
                __('This Idempotency-Key was already used with a different request.'),
                'idempotency_conflict',
                409,
            );
        }

        return $existing;
    }

    /** Canonical form used for both storing and comparing request bodies. */
    private static function normalise(array $data): array
    {
        $description = isset($data['description']) ? trim((string) $data['description']) : '';

        return [
            'amount' => (int) $data['amount'],
            'payer_phone' => (string) $data['payer_phone'],
            'reference' => trim((string) $data['reference']),
            'description' => $description === '' ? null : $description,
        ];
    }
}
