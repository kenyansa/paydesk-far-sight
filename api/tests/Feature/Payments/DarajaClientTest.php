<?php

use App\Modules\Payments\Mpesa\DarajaMpesaClient;
use App\Modules\Payments\Mpesa\MpesaRejectedException;
use App\Modules\Payments\Mpesa\MpesaUnavailableException;
use App\Modules\Payments\Mpesa\StkPushRequest;
use App\Modules\Payments\Mpesa\StkQueryResult;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * DarajaMpesaClient against faked HTTP: request shape, token caching, errors.
 */
beforeEach(function () {
    config(['services.mpesa' => array_merge(config('services.mpesa'), [
        'base_url' => 'https://sandbox.safaricom.co.ke',
        'consumer_key' => 'key',
        'consumer_secret' => 'secret',
        'passkey' => 'passkey',
        'shortcode' => '174379',
        'callback_base_url' => 'https://demo.ngrok.app/',
        'callback_secret' => 'cb-secret',
    ])]);
    $this->client = new DarajaMpesaClient;
    $this->request = new StkPushRequest(1500, '254712345678', 'INV-2041-LONG-REFERENCE', 'School fees for term one');
});

function fakeOauth(): array
{
    return ['https://sandbox.safaricom.co.ke/oauth/*' => Http::response(['access_token' => 'tok', 'expires_in' => '3599'])];
}

it('sends a well-formed STK Push and caches the OAuth token', function () {
    $this->travelTo(now('Africa/Nairobi')->setDateTime(2026, 12, 8, 14, 30, 5));
    Http::fake(fakeOauth() + ['*/stkpush/*' => Http::response([
        'MerchantRequestID' => 'm-1', 'CheckoutRequestID' => 'ws_CO_1', 'ResponseCode' => '0', 'CustomerMessage' => 'ok',
    ])]);

    $result = $this->client->stkPush($this->request);
    $this->client->stkPush($this->request);

    expect($result->checkoutRequestId)->toBe('ws_CO_1');
    Http::assertSentCount(3); // one token fetch, two pushes
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'stkpush')
        && $r->hasHeader('Authorization', 'Bearer tok')
        && $r['Password'] === base64_encode('174379passkey20261208143005')
        && $r['Timestamp'] === '20261208143005'
        && $r['TransactionType'] === 'CustomerPayBillOnline'
        && $r['Amount'] === 1500
        && $r['PartyA'] === '254712345678'
        && $r['CallBackURL'] === 'https://demo.ngrok.app/api/v1/mpesa/callback/cb-secret'
        && $r['AccountReference'] === 'INV-2041-LON'
        && $r['TransactionDesc'] === 'School fees f');
});

it('treats a 4xx as a rejection and a 5xx as unavailable', function () {
    Http::fake(fakeOauth() + ['*/stkpush/*' => Http::sequence()
        ->push(['errorCode' => '400.002.02', 'errorMessage' => 'Bad Request - Invalid PhoneNumber'], 400)
        ->push(['errorMessage' => 'Service unavailable'], 503)]);

    expect(fn () => $this->client->stkPush($this->request))->toThrow(MpesaRejectedException::class, 'Bad Request - Invalid PhoneNumber');
    expect(fn () => $this->client->stkPush($this->request))->toThrow(MpesaUnavailableException::class);
});

it('reads STK Query outcomes, including "still processing"', function () {
    Http::fake(fakeOauth() + ['*/stkpushquery/*' => Http::sequence()
        ->push(['ResponseCode' => '0', 'ResultCode' => '1032', 'ResultDesc' => 'Request cancelled by user'])
        ->push(['errorCode' => '500.001.1001', 'errorMessage' => 'The transaction is being processed'], 500)
        ->push(['errorMessage' => 'boom'], 502)]);

    expect($this->client->stkQuery('ws_CO_1'))->state->toBe(StkQueryResult::COMPLETED)->resultCode->toBe(1032);
    expect($this->client->stkQuery('ws_CO_1')->state)->toBe(StkQueryResult::PROCESSING);
    expect($this->client->stkQuery('ws_CO_1')->state)->toBe(StkQueryResult::ERROR);
});
