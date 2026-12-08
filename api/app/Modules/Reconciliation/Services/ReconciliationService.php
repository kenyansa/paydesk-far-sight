<?php

namespace App\Modules\Reconciliation\Services;

use App\Models\LedgerEntry;
use App\Models\MpesaCallback;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\ReconciliationItem;
use App\Models\ReconciliationRun;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Payments\Enums\LedgerEntryType;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Reconciliation\Enums\MismatchType;
use App\Modules\Reconciliation\Enums\ReconciliationRunStatus;
use App\Support\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reconciliation (spec 3.3): compare payments and the ledger with the raw
 * M-Pesa callbacks for a range of Nairobi calendar days, and record every
 * mismatch as a reconciliation_items row.
 *
 * A run only REPORTS. It never changes a payment or the ledger: fixing a
 * payment automatically could break the state machine (timeout → success is
 * not allowed). An admin resolves each item with a note instead.
 *
 * What is checked:
 *  - payments created in the range;
 *  - callbacks received in the range, plus any callback for those payments
 *    (a payment at 23:59 may be answered after midnight).
 *
 * Mismatch types (MismatchType, in spec order):
 *  1. callback_success_payment_not_success: ResultCode 0 callback, but the
 *     payment is not success/reversed, or no payment has that checkout id.
 *  2. payment_success_no_callback: success/reversed payment with no ResultCode 0
 *     callback (e.g. settled by the sweeper's STK Query).
 *  3. amount_mismatch: the callback's amount, the ledger credit or the ledger
 *     reversal differs from the payment amount (or a ledger entry is missing).
 *  4. duplicate_receipt: one M-Pesa receipt number on several checkouts.
 *  5. stuck_pending: still initiated/pending well past its STK expiry.
 */
class ReconciliationService
{
    private const TZ = 'Africa/Nairobi';

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  string  $from  Y-m-d (Nairobi day, inclusive)
     * @param  string  $to  Y-m-d (Nairobi day, inclusive)
     * @param  User|null  $admin  null for the nightly run
     */
    public function run(string $from, string $to, ?User $admin): ReconciliationRun
    {
        $run = new ReconciliationRun(['run_by' => $admin?->id, 'from_date' => $from, 'to_date' => $to]);
        $run->forceFill(['status' => ReconciliationRunStatus::Running])->save();

        try {
            DB::transaction(function () use ($run, $from, $to) {
                [$checked, $items] = $this->compare(
                    CarbonImmutable::parse($from, self::TZ)->startOfDay()->utc(),
                    CarbonImmutable::parse($to, self::TZ)->addDay()->startOfDay()->utc(),
                );

                foreach ($items as $item) {
                    $run->items()->create($item);
                }

                $run->forceFill([
                    'total_checked' => $checked,
                    'total_mismatches' => count($items),
                    'status' => ReconciliationRunStatus::Completed,
                ])->save();
            });
        } catch (Throwable $e) {
            $run->forceFill(['status' => ReconciliationRunStatus::Failed])->save();
            $this->audit->log('reconciliation.failed', $run, after: [
                'from' => $from, 'to' => $to, 'error' => $e->getMessage(),
            ], actor: $admin, system: $admin === null);
            report($e);

            throw new ApiException(__('The reconciliation run failed. Try again.'), 'reconciliation_failed', 500);
        }

        $this->audit->log('reconciliation.run', $run, after: [
            'from' => $from,
            'to' => $to,
            'total_checked' => $run->total_checked,
            'total_mismatches' => $run->total_mismatches,
        ], actor: $admin, system: $admin === null);

        return $run;
    }

    /** Mark a mismatch as handled, with the admin's note. Audited; only once. */
    public function resolve(ReconciliationItem $item, string $note, User $admin): ReconciliationItem
    {
        return DB::transaction(function () use ($item, $note, $admin) {
            $locked = ReconciliationItem::query()->lockForUpdate()->findOrFail($item->id);

            if ($locked->resolved_at !== null) {
                throw new ApiException(__('This item is already resolved.'), 'already_resolved', 409);
            }

            $locked->forceFill([
                'resolved_at' => now(),
                'resolved_by' => $admin->id,
                'resolution_note' => $note,
            ])->save();

            $this->audit->log('reconciliation.item_resolved', $locked,
                before: ['resolved' => false],
                after: ['resolved' => true, 'type' => $locked->type->value, 'run_id' => $locked->run_id, 'note' => $note],
                actor: $admin,
            );

            return $locked;
        });
    }

    /**
     * @return array{0: int, 1: list<array<string, mixed>>} payments checked, item rows
     */
    private function compare(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $payments = Payment::query()
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->orderBy('id')
            ->get();

        $checkoutIds = $payments->pluck('checkout_request_id')->filter()->values();

        $callbacks = MpesaCallback::query()
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('created_at', '>=', $start)->where('created_at', '<', $end))
                ->orWhereIn('checkout_request_id', $checkoutIds))
            ->orderBy('id')
            ->get();

        $successCallbacks = $callbacks->where('result_code', 0);
        $successByCheckout = $successCallbacks->groupBy('checkout_request_id');

        $items = [
            ...$this->callbackSuccessPaymentNotSuccess($successCallbacks),
            ...$this->paymentSuccessNoCallback($payments, $successByCheckout),
            ...$this->amountMismatches($payments, $successByCheckout),
            ...$this->duplicateReceipts($successCallbacks),
            ...$this->stuckPending($payments),
        ];

        return [$payments->count(), $items];
    }

    /** 1. M-Pesa says paid; PayDesk does not. One item per payment (or per orphan callback). */
    private function callbackSuccessPaymentNotSuccess(Collection $successCallbacks): array
    {
        $paymentsByCheckout = Payment::query()
            ->whereIn('checkout_request_id', $successCallbacks->pluck('checkout_request_id')->filter()->unique()->values())
            ->get()
            ->keyBy('checkout_request_id');

        $items = [];
        foreach ($successCallbacks->groupBy('checkout_request_id') as $checkoutId => $group) {
            /** @var MpesaCallback $callback */
            $callback = $group->first();
            $payment = $paymentsByCheckout->get($checkoutId);

            if ($payment !== null && in_array($payment->status, [PaymentStatus::Success, PaymentStatus::Reversed], true)) {
                continue;
            }

            $items[] = $this->item(MismatchType::CallbackSuccessPaymentNotSuccess, $payment, $callback, [
                'checkout_request_id' => $checkoutId ?: null,
                'payment_status' => $payment?->status->value,
                'receipt' => $callback->receiptNumber(),
                'callback_amount' => $callback->reportedAmount(),
                'processing_note' => $callback->processing_error,
                'reason' => $payment === null ? 'no_matching_payment' : 'payment_not_success',
            ]);
        }

        return $items;
    }

    /** 2. PayDesk says paid; no M-Pesa success callback on record. */
    private function paymentSuccessNoCallback(Collection $payments, Collection $successByCheckout): array
    {
        $paid = $payments->filter(fn (Payment $p) => $this->isPaid($p) && ! $successByCheckout->has($p->checkout_request_id));
        if ($paid->isEmpty()) {
            return [];
        }

        // Which part of PayDesk settled it (sweeper via STK Query, usually).
        $settledBy = PaymentEvent::query()
            ->whereIn('payment_id', $paid->pluck('id'))
            ->where('to_status', PaymentStatus::Success)
            ->pluck('source', 'payment_id');

        return $paid->map(fn (Payment $p) => $this->item(MismatchType::PaymentSuccessNoCallback, $p, null, [
            'payment_status' => $p->status->value,
            'receipt' => $p->mpesa_receipt,
            'settled_by' => $settledBy[$p->id]?->value ?? null,
        ]))->values()->all();
    }

    /** 3. Amounts: callback vs payment, ledger credit/reversal vs payment. */
    private function amountMismatches(Collection $payments, Collection $successByCheckout): array
    {
        $paid = $payments->filter(fn (Payment $p) => $this->isPaid($p));
        $ledger = LedgerEntry::query()
            ->whereIn('payment_id', $paid->pluck('id'))
            ->get()
            ->groupBy('payment_id');

        $items = [];
        foreach ($paid as $payment) {
            /** @var MpesaCallback|null $callback */
            $callback = $successByCheckout->get($payment->checkout_request_id)?->first();
            $reported = $callback?->reportedAmount();

            if ($callback !== null && $reported !== null && $reported !== $payment->amount) {
                $items[] = $this->item(MismatchType::AmountMismatch, $payment, $callback, [
                    'source' => 'callback', 'expected' => $payment->amount, 'actual' => $reported,
                ]);
            }

            $entries = $ledger->get($payment->id, collect())->keyBy(fn (LedgerEntry $e) => $e->type->value);
            $expected = [LedgerEntryType::Credit->value => $payment->amount];
            if ($payment->status === PaymentStatus::Reversed) {
                $expected[LedgerEntryType::Reversal->value] = -$payment->amount;
            }

            foreach ($expected as $type => $amount) {
                $actual = $entries->get($type)?->amount;
                if ($actual !== $amount) {
                    $items[] = $this->item(MismatchType::AmountMismatch, $payment, null, [
                        'source' => "ledger_{$type}", 'expected' => $amount, 'actual' => $actual,
                    ]);
                }
            }
        }

        return $items;
    }

    /**
     * 4. One receipt number, several checkouts. Looks at the success callbacks
     * in scope and at payments already holding those receipts (the payments
     * table cannot hold a duplicate: a unique index stops it, and the callback
     * job records the clash).
     */
    private function duplicateReceipts(Collection $successCallbacks): array
    {
        $byReceipt = [];
        foreach ($successCallbacks as $callback) {
            $receipt = $callback->receiptNumber();
            if ($receipt !== null && $callback->checkout_request_id !== null) {
                $byReceipt[$receipt]['callbacks'][$callback->checkout_request_id] ??= $callback;
            }
        }
        if ($byReceipt === []) {
            return [];
        }

        $holders = Payment::query()->whereIn('mpesa_receipt', array_keys($byReceipt))->get()->keyBy('mpesa_receipt');
        $byCheckout = Payment::query()
            ->whereIn('checkout_request_id', collect($byReceipt)->flatMap(fn ($r) => array_keys($r['callbacks']))->unique()->values())
            ->get()
            ->keyBy('checkout_request_id');

        $items = [];
        foreach ($byReceipt as $receipt => $entry) {
            $checkouts = array_keys($entry['callbacks']);
            $holder = $holders->get($receipt);
            if ($holder !== null && ! in_array($holder->checkout_request_id, $checkouts, true)) {
                $checkouts[] = $holder->checkout_request_id;
            }
            if (count($checkouts) < 2) {
                continue;
            }

            // Point at a payment that did NOT get the receipt, and its callback.
            $other = collect($entry['callbacks'])->first(fn ($cb, $checkout) => $holder?->checkout_request_id !== $checkout);
            $otherPayment = $other ? $byCheckout->get($other->checkout_request_id) : null;

            $items[] = $this->item(MismatchType::DuplicateReceipt, $otherPayment, $other, [
                'receipt' => $receipt,
                'checkout_request_ids' => array_values($checkouts),
                'payment_ids' => collect($checkouts)->map(fn ($c) => $byCheckout->get($c)?->id)
                    ->push($holder?->id)->filter()->unique()->sort()->values()->all(),
                'held_by_payment_id' => $holder?->id,
            ]);
        }

        return $items;
    }

    /** 5. Still waiting long after the STK prompt expired (the sweeper should have settled it). */
    private function stuckPending(Collection $payments): array
    {
        $grace = (int) config('paydesk.reconciliation.stuck_grace_seconds');
        $expirySeconds = (int) config('services.mpesa.stk_expiry_seconds');
        $cutoff = now()->subSeconds($grace);

        return $payments
            ->filter(fn (Payment $p) => ! $p->status->isTerminal())
            ->filter(fn (Payment $p) => ($p->expires_at ?? $p->created_at->copy()->addSeconds($expirySeconds))->lt($cutoff))
            ->map(fn (Payment $p) => $this->item(MismatchType::StuckPending, $p, null, [
                'payment_status' => $p->status->value,
                'expires_at' => $p->expires_at?->toIso8601String(),
                'minutes_overdue' => (int) floor(($p->expires_at ?? $p->created_at->copy()->addSeconds($expirySeconds))->diffInMinutes(now())),
            ]))
            ->values()
            ->all();
    }

    private function isPaid(Payment $payment): bool
    {
        return in_array($payment->status, [PaymentStatus::Success, PaymentStatus::Reversed], true);
    }

    /** @return array<string, mixed> a reconciliation_items row */
    private function item(MismatchType $type, ?Payment $payment, ?MpesaCallback $callback, array $details): array
    {
        return [
            'type' => $type,
            'payment_id' => $payment?->id,
            'callback_id' => $callback?->id,
            'details' => array_filter($details, fn ($v) => $v !== null),
        ];
    }
}
