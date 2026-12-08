<?php

namespace App\Modules\Payments\Console;

use App\Models\Payment;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Mpesa\ResultCodes;
use App\Modules\Payments\Services\CallbackIngestor;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Demo helper: completes a pending payment without Safaricom by feeding a
 * realistic Daraja STK callback through the same code path as the real
 * endpoint (store raw payload → queue ProcessMpesaCallback).
 *
 *   php artisan mpesa:simulate 42              # success
 *   php artisan mpesa:simulate 42 --code=1032  # payer cancelled
 *   php artisan mpesa:simulate 42 --code=1     # insufficient funds
 *   php artisan mpesa:simulate latest          # newest pending payment
 */
class SimulateMpesaCallback extends Command
{
    protected $signature = 'mpesa:simulate
        {payment : Payment id, or "latest" for the newest pending payment}
        {--code=0 : Daraja ResultCode (0 success, 1032 cancelled, 1 insufficient funds, 2001 wrong PIN)}
        {--amount= : Amount to report (default: the payment amount)}
        {--receipt= : M-Pesa receipt number to report (default: random)}';

    protected $description = 'Send a simulated M-Pesa STK callback for a pending payment';

    public function handle(CallbackIngestor $ingestor): int
    {
        $payment = $this->argument('payment') === 'latest'
            ? Payment::query()->where('status', PaymentStatus::Pending)->latest('id')->first()
            : Payment::find($this->argument('payment'));

        if ($payment === null || $payment->checkout_request_id === null) {
            $this->error('No such payment, or it has no STK Push yet (is the queue worker running?).');

            return self::FAILURE;
        }

        $code = (int) $this->option('code');
        $stk = [
            'MerchantRequestID' => $payment->merchant_request_id,
            'CheckoutRequestID' => $payment->checkout_request_id,
            'ResultCode' => $code,
            'ResultDesc' => ResultCodes::description($code),
        ];

        if ($code === ResultCodes::SUCCESS) {
            $stk['CallbackMetadata'] = ['Item' => [
                ['Name' => 'Amount', 'Value' => (int) ($this->option('amount') ?? $payment->amount)],
                ['Name' => 'MpesaReceiptNumber', 'Value' => $this->option('receipt') ?? strtoupper(Str::random(10))],
                ['Name' => 'TransactionDate', 'Value' => (int) now('Africa/Nairobi')->format('YmdHis')],
                ['Name' => 'PhoneNumber', 'Value' => (int) $payment->payer_phone],
            ]];
        }

        $stored = $ingestor->ingest(['Body' => ['stkCallback' => $stk]]);

        $this->info($stored
            ? "Callback #{$stored->id} queued for payment #{$payment->id} (ResultCode {$code})."
            : "Duplicate: a callback with ResultCode {$code} was already received for payment #{$payment->id}.");

        return self::SUCCESS;
    }
}
