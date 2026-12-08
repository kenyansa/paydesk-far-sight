<?php

namespace App\Modules\Payments\Services;

use App\Models\MpesaCallback;
use App\Modules\Payments\Jobs\ProcessMpesaCallback;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * First half of callback handling, shared by the HTTP endpoint and the
 * mpesa:simulate command: store the raw payload, queue processing, done.
 * Nothing here can fail on payment state, so Safaricom always gets an
 * immediate ResultCode 0.
 *
 * payload_hash = sha256(checkout_request_id | result_code) and is unique, so a
 * callback Safaricom retries is stored, and processed, only once.
 */
class CallbackIngestor
{
    /** @return MpesaCallback|null the stored row, or null if it was a duplicate */
    public function ingest(array $payload, string $rawBody = ''): ?MpesaCallback
    {
        $stk = $payload['Body']['stkCallback'] ?? [];
        $checkoutId = isset($stk['CheckoutRequestID']) ? (string) $stk['CheckoutRequestID'] : null;
        $resultCode = isset($stk['ResultCode']) && is_numeric($stk['ResultCode']) ? (int) $stk['ResultCode'] : null;

        // Malformed callbacks are still kept (for reconciliation), keyed by their raw content.
        $hash = $checkoutId !== null && $resultCode !== null
            ? hash('sha256', $checkoutId.'|'.$resultCode)
            : hash('sha256', 'raw|'.($rawBody !== '' ? $rawBody : json_encode($payload)));

        try {
            // Savepoint: in Postgres a unique violation would otherwise abort
            // any transaction the caller is in.
            $callback = DB::transaction(fn () => MpesaCallback::create([
                'checkout_request_id' => $checkoutId,
                'result_code' => $resultCode,
                'payload' => $payload,
                'payload_hash' => $hash,
            ]));
        } catch (UniqueConstraintViolationException) {
            return null; // already stored and queued
        }

        ProcessMpesaCallback::dispatch($callback->id)->afterCommit();

        return $callback;
    }
}
