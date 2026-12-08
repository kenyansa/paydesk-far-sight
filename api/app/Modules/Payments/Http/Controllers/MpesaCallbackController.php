<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Services\CallbackIngestor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /mpesa/callback/{secret}: Daraja STK result (no auth; the secret and
 * optional IP allowlist are checked by VerifyMpesaCallback).
 *
 * Stores the raw payload and queues processing, then answers ResultCode 0 at
 * once, whatever the payload says, so Safaricom never retries or times out.
 */
class MpesaCallbackController extends Controller
{
    public function __invoke(Request $request, CallbackIngestor $ingestor): JsonResponse
    {
        $raw = $request->getContent();
        $payload = json_decode($raw, true);

        $ingestor->ingest(is_array($payload) ? $payload : ['unparsed' => mb_substr($raw, 0, 10_000)], $raw);

        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }
}
