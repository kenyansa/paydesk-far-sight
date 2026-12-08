<?php

use App\Models\Merchant;
use App\Models\Payment;
use App\Models\User;
use App\Modules\Auth\Mail\OtpCodeMail;
use App\Modules\Payments\Mpesa\FakeMpesaClient;
use App\Modules\Payments\Mpesa\MpesaClient;
use App\Modules\Payments\Mpesa\ResultCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/*
 * Feature tests boot Laravel and run against the paydesk_test Postgres
 * database (phpunit.xml), rebuilt by RefreshDatabase. Unit tests stay plain.
 *
 * Run: docker compose exec app php artisan test
 */
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
 * Helpers shared by feature tests.
 */

/** The code from the most recently queued OTP email (call Mail::fake() first). */
function lastOtpCode(): string
{
    $mail = Mail::queued(OtpCodeMail::class)->last();

    expect($mail)->not->toBeNull('No OTP email was queued.');

    return $mail->code;
}

/** Run the password step and return the challenge id it hands out. */
function startLogin(string $email, string $password = 'password'): string
{
    return test()->postJson('/api/v1/auth/login', ['email' => $email, 'password' => $password])
        ->assertOk()
        ->json('challenge.challenge_id');
}

/** Authenticate as a merchant's owner with a merchant-role token. */
function actingAsMerchant(Merchant $merchant): Merchant
{
    Sanctum::actingAs($merchant->user, ['merchant']);

    return $merchant;
}

/** Authenticate as a (new) admin with an admin-role token. */
function actingAsAdmin(): User
{
    $admin = User::factory()->admin()->create();
    Sanctum::actingAs($admin, ['admin']);

    return $admin;
}

/** A fake PDF upload for KYC tests. */
function fakePdf(string $name = 'document.pdf', int $kilobytes = 120): UploadedFile
{
    return UploadedFile::fake()->create($name, $kilobytes, 'application/pdf');
}

/** The singleton fake M-Pesa client (MPESA_FAKE=true in phpunit.xml). */
function fakeMpesa(): FakeMpesaClient
{
    return app(MpesaClient::class);
}

/** A realistic Daraja STK callback body. */
function stkCallback(Payment $payment, int $code = 0, array $meta = []): array
{
    $stk = [
        'MerchantRequestID' => $payment->merchant_request_id,
        'CheckoutRequestID' => $payment->checkout_request_id,
        'ResultCode' => $code,
        'ResultDesc' => ResultCodes::description($code),
    ];

    if ($code === 0) {
        $meta += [
            'Amount' => $payment->amount,
            'MpesaReceiptNumber' => 'SKX'.strtoupper(Str::random(7)),
            'TransactionDate' => 20261208143005,
            'PhoneNumber' => (int) $payment->payer_phone,
        ];
        $stk['CallbackMetadata'] = ['Item' => collect($meta)->map(fn ($v, $k) => ['Name' => $k, 'Value' => $v])->values()->all()];
    }

    return ['Body' => ['stkCallback' => $stk]];
}

/** POST a callback to the real endpoint with the configured secret. */
function postCallback(array $body): TestResponse
{
    return test()->postJson('/api/v1/mpesa/callback/'.config('services.mpesa.callback_secret'), $body);
}
