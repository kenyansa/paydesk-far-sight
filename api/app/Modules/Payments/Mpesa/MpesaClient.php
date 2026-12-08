<?php

namespace App\Modules\Payments\Mpesa;

/**
 * The M-Pesa operations PayDesk needs. Bound in AppServiceProvider to
 * DarajaMpesaClient, or to FakeMpesaClient when services.mpesa.fake is on
 * (tests and offline demos, so nothing depends on Safaricom being up).
 */
interface MpesaClient
{
    /**
     * Ask Safaricom to send an STK Push prompt to the payer's phone.
     *
     * @throws MpesaRejectedException the request was refused (permanent: do not retry)
     * @throws MpesaUnavailableException network/server trouble (transient: retry)
     */
    public function stkPush(StkPushRequest $request): StkPushResult;

    /** Look up the outcome of an earlier STK Push (used by the timeout sweeper). */
    public function stkQuery(string $checkoutRequestId): StkQueryResult;
}
