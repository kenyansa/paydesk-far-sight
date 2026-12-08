<?php

use App\Models\Merchant;
use App\Models\User;
use App\Modules\Auth\Mail\OtpCodeMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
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
