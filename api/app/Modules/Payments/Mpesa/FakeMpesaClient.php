<?php

namespace App\Modules\Payments\Mpesa;

use Illuminate\Support\Str;

/**
 * Offline stand-in for Daraja (tests and the demo). STK Push always succeeds
 * with made-up ids unless told otherwise; the payment then completes when
 * `php artisan mpesa:simulate` sends a callback. STK Query answers
 * "processing" by default, so the sweeper times unpaid payments out.
 *
 * Bound as a singleton, so tests can script it:
 *   app(MpesaClient::class)->failNextPush(new MpesaRejectedException('Invalid phone'));
 *   app(MpesaClient::class)->queryResults['ws_CO_1'] = StkQueryResult::completed(0, 'OK');
 */
class FakeMpesaClient implements MpesaClient
{
    /** @var list<StkPushRequest> pushes received, for assertions */
    public array $pushes = [];

    /** @var array<string, StkQueryResult> scripted query answers by checkout id */
    public array $queryResults = [];

    private ?MpesaException $nextPushError = null;

    public function failNextPush(MpesaException $error): void
    {
        $this->nextPushError = $error;
    }

    public function stkPush(StkPushRequest $request): StkPushResult
    {
        if ($this->nextPushError !== null) {
            [$error, $this->nextPushError] = [$this->nextPushError, null];
            throw $error;
        }

        $this->pushes[] = $request;
        $id = strtoupper(Str::random(10));

        return new StkPushResult(
            merchantRequestId: 'FAKE-'.$id,
            checkoutRequestId: 'ws_CO_FAKE_'.$id,
            customerMessage: 'Success. Request accepted for processing',
        );
    }

    public function stkQuery(string $checkoutRequestId): StkQueryResult
    {
        return $this->queryResults[$checkoutRequestId]
            ?? StkQueryResult::processing('The transaction is being processed');
    }
}
