<?php

use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\NotificationLog;
use App\Models\User;
use App\Modules\Auth\Enums\OtpPurpose;
use App\Modules\Auth\Mail\OtpCodeMail;
use Illuminate\Support\Facades\Mail;

/*
 * POST /auth/register and POST /auth/verify-email (spec §3.1).
 */
beforeEach(fn () => Mail::fake());

function privatePayload(array $overrides = []): array
{
    return array_merge([
        'type' => 'private',
        'name' => 'Amina Otieno',
        'email' => 'Amina@Example.com',
        'phone' => '254711222333',
        'password' => 'secret123',
        'business_name' => 'Amina Foods',
        'registration_no' => 'PVT-2026-001',
        'kra_pin' => 'p051234567x',
    ], $overrides);
}

it('registers a private merchant in draft and emails a verification code', function () {
    $response = $this->postJson('/api/v1/auth/register', privatePayload())
        ->assertCreated()
        ->assertJsonPath('user.email', 'amina@example.com')
        ->assertJsonPath('user.role', 'merchant')
        ->assertJsonPath('user.email_verified_at', null)
        ->assertJsonPath('merchant.status', 'draft')
        ->assertJsonPath('merchant.kra_pin', 'P051234567X')
        ->assertJsonPath('merchant.shortcode', '174379')
        ->assertJsonPath('challenge.purpose', 'email_verify')
        ->assertJsonMissingPath('user.password');

    expect($response->json('challenge.challenge_id'))->toBeUuid();

    Mail::assertQueued(OtpCodeMail::class, fn (OtpCodeMail $mail) => $mail->hasTo('amina@example.com')
        && $mail->purpose === OtpPurpose::EmailVerify);

    $user = User::firstWhere('email', 'amina@example.com');
    expect(AuditLog::where('action', 'user.registered')->where('entity_id', $user->id)->exists())->toBeTrue();
    expect(NotificationLog::where('user_id', $user->id)->where('template', 'otp_email_verify')->sole()->payload)
        ->not->toHaveKey('code');
});

it('registers a government merchant with entity fields', function () {
    $this->postJson('/api/v1/auth/register', [
        'type' => 'government',
        'name' => 'Officer Wanjiru',
        'email' => 'officer@county.go.ke',
        'phone' => '254722000111',
        'password' => 'secret123',
        'business_name' => 'County Revenue Office',
        'entity_code' => 'GOV-047',
        'department' => 'Finance',
    ])->assertCreated()
        ->assertJsonPath('merchant.type', 'government')
        ->assertJsonPath('merchant.entity_code', 'GOV-047')
        ->assertJsonPath('merchant.registration_no', null);
});

it('registers a payer without a merchant', function () {
    $this->postJson('/api/v1/auth/register', [
        'type' => 'payer',
        'name' => 'Brian Kip',
        'email' => 'brian@example.com',
        'phone' => '254733444555',
        'password' => 'secret123',
    ])->assertCreated()
        ->assertJsonPath('user.role', 'payer')
        ->assertJsonPath('merchant', null);

    expect(Merchant::count())->toBe(0);
});

it('ignores a role sent in the body', function () {
    $this->postJson('/api/v1/auth/register', privatePayload(['role' => 'admin']))
        ->assertCreated()
        ->assertJsonPath('user.role', 'merchant');
});

it('validates type-specific fields and formats', function () {
    $this->postJson('/api/v1/auth/register', privatePayload([
        'phone' => '0711222333',
        'kra_pin' => 'bad',
        'registration_no' => null,
        'entity_code' => 'GOV-1',
    ]))->assertUnprocessable()
        ->assertJsonPath('code', 'validation_error')
        ->assertJsonValidationErrors(['phone', 'kra_pin', 'registration_no', 'entity_code']);
});

it('rejects a duplicate email or phone', function () {
    User::factory()->create(['email' => 'amina@example.com', 'phone' => '254711222333']);

    $this->postJson('/api/v1/auth/register', privatePayload())
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'phone']);
});

it('verifies the email with the emailed code', function () {
    $challengeId = $this->postJson('/api/v1/auth/register', privatePayload())->json('challenge.challenge_id');

    $this->postJson('/api/v1/auth/verify-email', ['challenge_id' => $challengeId, 'code' => lastOtpCode()])
        ->assertOk()
        ->assertJsonPath('user.email', 'amina@example.com');

    expect(User::firstWhere('email', 'amina@example.com')->email_verified_at)->not->toBeNull();
    expect(AuditLog::where('action', 'auth.email_verified')->exists())->toBeTrue();
});

it('does not accept an email-verification code as a login code', function () {
    $challengeId = $this->postJson('/api/v1/auth/register', privatePayload())->json('challenge.challenge_id');

    $this->postJson('/api/v1/auth/verify-otp', ['challenge_id' => $challengeId, 'code' => lastOtpCode()])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'otp_invalid_challenge');
});
