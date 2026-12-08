<?php

use App\Models\Merchant;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/*
 * API messages follow Accept-Language (en default, sw supported), so the
 * portal and the app can show them as they are, in the user's language.
 */

it('answers in English by default and says so', function () {
    $this->postJson('/api/v1/auth/login', ['email' => 'nobody@example.com', 'password' => 'wrong-pass1'])
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Incorrect email or password.')
        ->assertHeader('Content-Language', 'en');
});

it('answers in Kiswahili when asked', function () {
    $this->withHeader('Accept-Language', 'sw-KE,sw;q=0.9,en;q=0.8')
        ->postJson('/api/v1/auth/login', ['email' => 'nobody@example.com', 'password' => 'wrong-pass1'])
        ->assertUnauthorized()
        ->assertJsonPath('code', 'invalid_credentials')
        ->assertJsonPath('message', 'Barua pepe au nenosiri si sahihi.')
        ->assertHeader('Content-Language', 'sw');
});

it('falls back to English for languages it does not have', function () {
    $this->withHeader('Accept-Language', 'fr-FR,fr;q=0.9')
        ->getJson('/api/v1/me')
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Unauthenticated.');
});

it('translates validation messages and field names, keeping the codes', function () {
    $this->withHeader('Accept-Language', 'sw')
        ->postJson('/api/v1/auth/register', ['type' => 'private', 'phone' => '0712'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_error')
        ->assertJsonPath('message', 'Uthibitishaji umeshindikana')
        ->assertJsonPath('errors.email.0', 'Sehemu ya barua pepe inahitajika.')
        ->assertJsonPath('errors.phone.0', 'Tumia muundo 2547XXXXXXXX.');
});

it('translates payment errors', function () {
    actingAsMerchant(Merchant::factory()->create()); // still a draft: payments locked
    $this->withHeaders(['Accept-Language' => 'sw', 'Idempotency-Key' => (string) Str::uuid()])
        ->postJson('/api/v1/payments', ['amount' => 100, 'payer_phone' => '254712345678', 'reference' => 'INV-1'])
        ->assertForbidden()
        ->assertJsonPath('code', 'merchant_not_active')
        ->assertJsonPath('message', 'Akaunti yako ya mfanyabiashara bado haijaanza kutumika. Malipo yatafunguliwa KYC itakapoidhinishwa.');
});

it('uses singular and plural for OTP attempts in Kiswahili', function () {
    Mail::fake();
    $challengeId = startLogin(User::factory()->create(['email' => 'otp@example.com'])->email);
    $wrong = lastOtpCode() === '000000' ? '111111' : '000000';

    $this->withHeader('Accept-Language', 'sw')
        ->postJson('/api/v1/auth/verify-otp', ['challenge_id' => $challengeId, 'code' => $wrong])
        ->assertJsonPath('message', 'Msimbo si sahihi. Umebaki na majaribio 4.');
    foreach ([3, 2] as $ignored) {
        $this->postJson('/api/v1/auth/verify-otp', ['challenge_id' => $challengeId, 'code' => $wrong]);
    }
    $this->withHeader('Accept-Language', 'sw')
        ->postJson('/api/v1/auth/verify-otp', ['challenge_id' => $challengeId, 'code' => $wrong])
        ->assertJsonPath('message', 'Msimbo si sahihi. Umebaki na jaribio 1.');
});

it('has a Kiswahili translation for every message the API sends', function () {
    $sw = json_decode(File::get(lang_path('sw.json')), true);
    $keys = collect(File::allFiles(app_path()))
        ->flatMap(fn ($file) => preg_match_all("/(?:__|trans_choice)\\('((?:[^'\\\\]|\\\\.)+)'/", $file->getContents(), $m) ? $m[1] : [])
        ->map(fn (string $key) => stripslashes($key))
        ->reject(fn (string $key) => str_starts_with($key, 'statuses.'))
        ->unique();

    expect($keys->count())->toBeGreaterThan(40)
        ->and($keys->reject(fn ($key) => array_key_exists($key, $sw))->values()->all())->toBe([]);
});

it('has Kiswahili for every merchant status used in messages', function () {
    $en = require lang_path('en/statuses.php');
    $sw = require lang_path('sw/statuses.php');
    expect(array_keys($sw['merchant']))->toBe(array_keys($en['merchant']));
});
