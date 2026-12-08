<?php

use App\Models\AuditLog;
use App\Models\OtpChallenge;
use App\Models\User;
use App\Modules\Auth\Enums\OtpPurpose;
use App\Modules\Auth\Mail\OtpCodeMail;
use App\Modules\Auth\Services\OtpService;
use App\Support\ApiException;
use Illuminate\Support\Facades\Mail;

/*
 * Two-step sign-in: password → OTP → Sanctum token (spec §3.4).
 * OTPs: 6 digits, hashed, 5-minute expiry, max 5 attempts, single use.
 */
beforeEach(function () {
    Mail::fake();
    $this->user = User::factory()->create(['email' => 'merchant@example.com']);
});

it('issues a challenge and emails a hashed 6-digit code', function () {
    $response = $this->postJson('/api/v1/auth/login', ['email' => 'MERCHANT@example.com', 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('challenge.purpose', 'login')
        ->assertJsonMissingPath('challenge.id')
        ->assertJsonMissingPath('challenge.code');

    $code = lastOtpCode();
    expect($code)->toMatch('/^\d{6}$/');

    $challenge = OtpChallenge::firstWhere('public_id', $response->json('challenge.challenge_id'));
    expect($challenge->code_hash)->not->toBe($code)
        ->and($challenge->expires_at->diffInSeconds(now()->addMinutes(5), true))->toBeLessThan(5);
});

it('rejects a wrong password with a generic error and audits it', function () {
    $this->postJson('/api/v1/auth/login', ['email' => 'merchant@example.com', 'password' => 'nope'])
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Incorrect email or password.', 'code' => 'invalid_credentials']);

    $this->postJson('/api/v1/auth/login', ['email' => 'ghost@example.com', 'password' => 'nope'])
        ->assertUnauthorized()
        ->assertJsonPath('code', 'invalid_credentials');

    $failures = AuditLog::where('action', 'auth.login_failed')->orderBy('id')->get();
    expect($failures)->toHaveCount(2)
        ->and($failures[0]->actor_id)->toBe($this->user->id)
        ->and($failures[0]->after['reason'])->toBe('invalid_password')
        ->and($failures[0]->after)->not->toHaveKey('password')
        ->and($failures[1]->actor_id)->toBeNull()
        ->and($failures[1]->after['reason'])->toBe('unknown_email');

    Mail::assertNothingQueued();
});

it('returns a role-scoped token for the right code and audits the login', function () {
    $challengeId = startLogin('merchant@example.com');

    $response = $this->postJson('/api/v1/auth/verify-otp', ['challenge_id' => $challengeId, 'code' => lastOtpCode()])
        ->assertOk()
        ->assertJsonPath('user.id', $this->user->id)
        ->assertJsonStructure(['token', 'token_expires_at', 'user', 'merchant']);

    $token = $this->user->tokens()->sole();
    expect($token->abilities)->toBe(['merchant'])
        ->and($token->expires_at)->not->toBeNull();

    expect(AuditLog::where('action', 'auth.login')->where('actor_id', $this->user->id)->exists())->toBeTrue();

    $this->withToken($response->json('token'))->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('user.email', 'merchant@example.com');
});

it('counts wrong codes and locks the challenge after 5 attempts', function () {
    $challengeId = startLogin('merchant@example.com');
    $code = lastOtpCode();
    $wrong = $code === '000000' ? '111111' : '000000';

    foreach ([4, 3, 2, 1] as $left) {
        $this->postJson('/api/v1/auth/verify-otp', ['challenge_id' => $challengeId, 'code' => $wrong])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'otp_invalid')
            ->assertJsonPath('message', $left === 1 ? 'Incorrect code. 1 attempt left.' : "Incorrect code. {$left} attempts left.");
    }

    $this->postJson('/api/v1/auth/verify-otp', ['challenge_id' => $challengeId, 'code' => $wrong])
        ->assertTooManyRequests()
        ->assertJsonPath('code', 'otp_locked');

    expect(OtpChallenge::firstWhere('public_id', $challengeId)->attempts)->toBe(5);
    expect(AuditLog::where('action', 'auth.login_failed')->count())->toBe(5);

    // Even the right code is refused now (checked directly: the route throttle is also spent).
    expect(fn () => app(OtpService::class)->verify($challengeId, $code, OtpPurpose::Login))
        ->toThrow(ApiException::class, 'Too many wrong codes. Request a new one.');
    expect($this->user->tokens()->count())->toBe(0);
});

it('rejects an expired code', function () {
    $challengeId = startLogin('merchant@example.com');
    $code = lastOtpCode();

    $this->travel(5)->minutes();
    $this->travel(1)->seconds();

    $this->postJson('/api/v1/auth/verify-otp', ['challenge_id' => $challengeId, 'code' => $code])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'otp_expired');
});

it('accepts a code only once', function () {
    $challengeId = startLogin('merchant@example.com');
    $code = lastOtpCode();

    $this->postJson('/api/v1/auth/verify-otp', ['challenge_id' => $challengeId, 'code' => $code])->assertOk();
    $this->postJson('/api/v1/auth/verify-otp', ['challenge_id' => $challengeId, 'code' => $code])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'otp_invalid_challenge');
});

it('invalidates the previous code when a new one is issued', function () {
    $first = startLogin('merchant@example.com');
    $firstCode = lastOtpCode();

    $second = $this->postJson('/api/v1/auth/resend-otp', ['challenge_id' => $first])
        ->assertOk()
        ->json('challenge.challenge_id');

    expect($second)->not->toBe($first);
    Mail::assertQueuedCount(2);

    $this->postJson('/api/v1/auth/verify-otp', ['challenge_id' => $first, 'code' => $firstCode])
        ->assertJsonPath('code', 'otp_invalid_challenge');
    $this->postJson('/api/v1/auth/verify-otp', ['challenge_id' => $second, 'code' => lastOtpCode()])
        ->assertOk();
});

it('sends unverified accounts an email-verification challenge instead', function () {
    User::factory()->unverified()->create(['email' => 'new@example.com']);

    $this->postJson('/api/v1/auth/login', ['email' => 'new@example.com', 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('challenge.purpose', 'email_verify');

    Mail::assertQueued(OtpCodeMail::class, fn (OtpCodeMail $mail) => $mail->purpose === OtpPurpose::EmailVerify);
});

it('sends the email in the user locale', function () {
    User::factory()->create(['email' => 'sw@example.com', 'locale' => 'sw']);
    startLogin('sw@example.com');

    Mail::assertQueued(OtpCodeMail::class, fn (OtpCodeMail $mail) => $mail->locale === 'sw');
});

it('revokes only the current token on logout', function () {
    $other = $this->user->createToken('other', ['merchant'])->plainTextToken;
    $challengeId = startLogin('merchant@example.com');
    $token = $this->postJson('/api/v1/auth/verify-otp', ['challenge_id' => $challengeId, 'code' => lastOtpCode()])
        ->json('token');

    $this->withToken($token)->postJson('/api/v1/auth/logout')->assertNoContent();

    expect($this->user->tokens()->pluck('name')->all())->toBe(['other']);
    expect(AuditLog::where('action', 'auth.logout')->exists())->toBeTrue();

    app('auth')->forgetGuards();
    $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    app('auth')->forgetGuards();
    $this->withToken($other)->getJson('/api/v1/me')->assertOk();
});
