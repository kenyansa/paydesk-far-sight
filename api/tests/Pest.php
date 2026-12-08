<?php

use App\Modules\Auth\Mail\OtpCodeMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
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
