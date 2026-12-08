<?php

use App\Models\User;
use Illuminate\Support\Facades\Mail;

/*
 * Throttles from CLAUDE.md: login 5/min, OTP verify 5 per challenge.
 */
beforeEach(fn () => Mail::fake());

it('allows 5 login attempts per minute, then answers 429', function () {
    User::factory()->create(['email' => 'merchant@example.com']);

    foreach (range(1, 5) as $_) {
        $this->postJson('/api/v1/auth/login', ['email' => 'merchant@example.com', 'password' => 'wrong'])
            ->assertUnauthorized();
    }

    $this->postJson('/api/v1/auth/login', ['email' => 'merchant@example.com', 'password' => 'password'])
        ->assertTooManyRequests()
        ->assertJsonPath('code', 'too_many_requests')
        ->assertHeader('Retry-After');

    // The limit is per email + IP: another account is unaffected.
    User::factory()->create(['email' => 'other@example.com']);
    $this->postJson('/api/v1/auth/login', ['email' => 'other@example.com', 'password' => 'password'])->assertOk();

    // And it resets after a minute.
    $this->travel(61)->seconds();
    $this->postJson('/api/v1/auth/login', ['email' => 'merchant@example.com', 'password' => 'password'])->assertOk();
});

it('throttles OTP verification at 5 requests per challenge', function () {
    User::factory()->create(['email' => 'merchant@example.com']);
    $challengeId = startLogin('merchant@example.com');
    $wrong = lastOtpCode() === '000000' ? '111111' : '000000';

    foreach (range(1, 5) as $_) {
        $this->postJson('/api/v1/auth/verify-otp', ['challenge_id' => $challengeId, 'code' => $wrong]);
    }

    $this->postJson('/api/v1/auth/verify-otp', ['challenge_id' => $challengeId, 'code' => lastOtpCode()])
        ->assertTooManyRequests()
        ->assertJsonPath('code', 'too_many_requests');
});
