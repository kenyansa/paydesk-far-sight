<?php

use App\Models\User;
use App\Modules\Auth\Enums\UserRole;
use Illuminate\Support\Facades\Mail;

/*
 * Public demo mode (config paydesk.demo): the shared demo accounts get their
 * login code in the API response instead of by email. Everyone else, and
 * everyone when demo mode is off, gets the normal emailed code.
 */
beforeEach(function () {
    Mail::fake();
    config([
        'paydesk.demo.accounts' => ' Admin@PayDesk.test , merchant@paydesk.test,missing@paydesk.test',
        'paydesk.demo.password' => 'demo-pass-1',
    ]);
    $this->admin = User::factory()->admin()->create(['email' => 'admin@paydesk.test', 'name' => 'Demo Admin']);
    $this->merchant = User::factory()->create(['email' => 'merchant@paydesk.test', 'name' => 'Demo Merchant']);
    $this->other = User::factory()->create(['email' => 'real@example.com']);
});

it('returns the code for a demo account and sends no email', function () {
    config(['paydesk.demo.enabled' => true]);

    $response = $this->postJson('/api/v1/auth/login', ['email' => 'admin@paydesk.test', 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('challenge.purpose', 'login');

    $code = $response->json('challenge.demo_code');
    expect($code)->toMatch('/^\d{6}$/');
    Mail::assertNothingQueued();
    Mail::assertNothingSent();

    // The code works like an emailed one.
    $this->postJson('/api/v1/auth/verify-otp', ['challenge_id' => $response->json('challenge.challenge_id'), 'code' => $code])
        ->assertOk()
        ->assertJsonPath('user.role', 'admin');
});

it('still emails the code to accounts that are not demo accounts', function () {
    config(['paydesk.demo.enabled' => true]);

    $this->postJson('/api/v1/auth/login', ['email' => 'real@example.com', 'password' => 'password'])
        ->assertOk()
        ->assertJsonMissingPath('challenge.demo_code');

    expect(lastOtpCode())->toMatch('/^\d{6}$/');
});

it('never returns the code when demo mode is off', function () {
    config(['paydesk.demo.enabled' => false]);

    $this->postJson('/api/v1/auth/login', ['email' => 'admin@paydesk.test', 'password' => 'password'])
        ->assertOk()
        ->assertJsonMissingPath('challenge.demo_code');

    expect(lastOtpCode())->toMatch('/^\d{6}$/');
});

it('returns a fresh demo code on resend', function () {
    config(['paydesk.demo.enabled' => true]);

    $first = $this->postJson('/api/v1/auth/login', ['email' => 'merchant@paydesk.test', 'password' => 'password'])->json('challenge');

    $this->postJson('/api/v1/auth/resend-otp', ['challenge_id' => $first['challenge_id']])
        ->assertOk()
        ->assertJsonPath('challenge.demo_code', fn ($code) => is_string($code) && preg_match('/^\d{6}$/', $code) === 1);

    Mail::assertNothingQueued();
});

it('lists the existing demo accounts and password only in demo mode', function () {
    $this->getJson('/api/v1/demo')->assertOk()->assertExactJson(['enabled' => false, 'payer_app_url' => null]);

    config(['paydesk.demo.enabled' => true, 'paydesk.payer_app_url' => '/pay/']);

    $this->getJson('/api/v1/demo')
        ->assertOk()
        ->assertExactJson([
            'enabled' => true,
            'payer_app_url' => '/pay/',
            'password' => 'demo-pass-1',
            'accounts' => [
                ['email' => 'admin@paydesk.test', 'role' => UserRole::Admin->value, 'name' => 'Demo Admin'],
                ['email' => 'merchant@paydesk.test', 'role' => UserRole::Merchant->value, 'name' => 'Demo Merchant'],
            ],
        ]);
});
