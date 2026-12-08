<?php

namespace App\Modules\Payments\Mpesa;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Safaricom Daraja: OAuth, STK Push (Lipa na M-Pesa Online) and STK Query.
 * Credentials come from config/services.php (env vars, never committed).
 *
 * All merchants collect through the configured shortcode: Daraja's STK
 * password is derived from the shortcode's passkey, and PayDesk holds one
 * (the sandbox 174379). Each merchant's own shortcode column is for display.
 */
class DarajaMpesaClient implements MpesaClient
{
    private const TOKEN_CACHE_KEY = 'mpesa:oauth_token';

    /** Daraja's "still being processed" error code for STK Query. */
    private const QUERY_PROCESSING = '500.001.1001';

    public function stkPush(StkPushRequest $request): StkPushResult
    {
        $timestamp = $this->timestamp();

        $response = $this->send('/mpesa/stkpush/v1/processrequest', [
            'BusinessShortCode' => $this->config('shortcode'),
            'Password' => $this->password($timestamp),
            'Timestamp' => $timestamp,
            'TransactionType' => 'CustomerPayBillOnline',
            'Amount' => $request->amount,
            'PartyA' => $request->phone,
            'PartyB' => $this->config('shortcode'),
            'PhoneNumber' => $request->phone,
            'CallBackURL' => $this->callbackUrl(),
            // Daraja limits: AccountReference 12 chars, TransactionDesc 13 chars.
            'AccountReference' => mb_substr($request->reference, 0, 12),
            'TransactionDesc' => mb_substr($request->description ?: 'Payment', 0, 13),
        ]);

        $body = $response->json() ?? [];

        if ($response->successful() && (string) ($body['ResponseCode'] ?? '') === '0') {
            return new StkPushResult(
                (string) $body['MerchantRequestID'],
                (string) $body['CheckoutRequestID'],
                $body['CustomerMessage'] ?? null,
            );
        }

        if ($response->clientError()) {
            throw new MpesaRejectedException($body['errorMessage'] ?? $body['ResponseDescription'] ?? 'M-Pesa rejected the request.');
        }

        throw new MpesaUnavailableException('M-Pesa returned HTTP '.$response->status().'.');
    }

    public function stkQuery(string $checkoutRequestId): StkQueryResult
    {
        $timestamp = $this->timestamp();

        try {
            $response = $this->send('/mpesa/stkpushquery/v1/query', [
                'BusinessShortCode' => $this->config('shortcode'),
                'Password' => $this->password($timestamp),
                'Timestamp' => $timestamp,
                'CheckoutRequestID' => $checkoutRequestId,
            ]);
        } catch (MpesaUnavailableException $e) {
            return StkQueryResult::error($e->getMessage());
        }

        $body = $response->json() ?? [];

        if (($body['errorCode'] ?? null) === self::QUERY_PROCESSING) {
            return StkQueryResult::processing($body['errorMessage'] ?? null);
        }

        if ($response->successful() && isset($body['ResultCode'])) {
            return StkQueryResult::completed((int) $body['ResultCode'], (string) ($body['ResultDesc'] ?? ''));
        }

        return StkQueryResult::error($body['errorMessage'] ?? 'HTTP '.$response->status());
    }

    /** POST with a bearer token; a 401 drops the cached token so the next try fetches a new one. */
    private function send(string $path, array $payload): Response
    {
        try {
            $response = $this->http()->withToken($this->accessToken())->post($path, $payload);
        } catch (ConnectionException $e) {
            throw new MpesaUnavailableException('Could not reach M-Pesa: '.$e->getMessage(), previous: $e);
        }

        if ($response->status() === 401) {
            Cache::forget(self::TOKEN_CACHE_KEY);
            throw new MpesaUnavailableException('M-Pesa rejected the access token.');
        }

        return $response;
    }

    /** OAuth token, cached until a minute before Daraja says it expires. */
    private function accessToken(): string
    {
        $cached = Cache::get(self::TOKEN_CACHE_KEY);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        try {
            $response = $this->http()
                ->withBasicAuth((string) $this->config('consumer_key'), (string) $this->config('consumer_secret'))
                ->get('/oauth/v1/generate', ['grant_type' => 'client_credentials']);
        } catch (ConnectionException $e) {
            throw new MpesaUnavailableException('Could not reach M-Pesa OAuth: '.$e->getMessage(), previous: $e);
        }

        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token)) {
            throw new MpesaUnavailableException('M-Pesa OAuth failed with HTTP '.$response->status().'.');
        }

        $ttl = max(60, (int) $response->json('expires_in', 3599) - 60);
        Cache::put(self::TOKEN_CACHE_KEY, $token, $ttl);

        return $token;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl((string) $this->config('base_url'))
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout((int) $this->config('timeout_seconds', 15));
    }

    /** Daraja wants local Kenyan time, YmdHis. */
    private function timestamp(): string
    {
        return now('Africa/Nairobi')->format('YmdHis');
    }

    private function password(string $timestamp): string
    {
        return base64_encode($this->config('shortcode').$this->config('passkey').$timestamp);
    }

    private function callbackUrl(): string
    {
        return rtrim((string) $this->config('callback_base_url'), '/')
            .'/api/v1/mpesa/callback/'.$this->config('callback_secret');
    }

    private function config(string $key, mixed $default = null): mixed
    {
        return config("services.mpesa.{$key}", $default);
    }
}
