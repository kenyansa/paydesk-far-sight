<?php

use App\Models\Merchant;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

/*
 * GET /me and PATCH /me/locale.
 */
it('returns the user with their merchant status', function () {
    $merchant = Merchant::factory()->create();
    Sanctum::actingAs($merchant->user, ['merchant']);

    $this->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('user.id', $merchant->user_id)
        ->assertJsonPath('merchant.id', $merchant->id)
        ->assertJsonPath('merchant.status', $merchant->status->value);
});

it('returns a null merchant for admins', function () {
    Sanctum::actingAs(User::factory()->admin()->create(), ['admin']);

    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('merchant', null);
});

it('updates the locale', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user, ['merchant']);

    $this->patchJson('/api/v1/me/locale', ['locale' => 'sw'])
        ->assertOk()
        ->assertJsonPath('user.locale', 'sw');

    $this->patchJson('/api/v1/me/locale', ['locale' => 'fr'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('locale');

    expect($user->fresh()->locale->value)->toBe('sw');
});

it('rejects unauthenticated requests', function () {
    $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
});
