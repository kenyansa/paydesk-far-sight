<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

/*
 * EnsureRole (`role:` middleware): the user's role and the token's ability
 * must both match. Temporary routes stand in for the module routes of later phases.
 */
beforeEach(function () {
    Route::prefix('api/v1/_test')->middleware('auth:sanctum')->group(function () {
        Route::get('/admin', fn () => 'ok')->middleware('role:admin');
        Route::get('/merchant', fn () => 'ok')->middleware('role:merchant');
        Route::get('/staff', fn () => 'ok')->middleware('role:merchant,admin');
        Route::get('/payer', fn () => 'ok')->middleware('role:payer');
    });
});

dataset('gates', [
    // role,      route,      allowed
    ['admin', 'admin', true],
    ['merchant', 'admin', false],
    ['payer', 'admin', false],
    ['merchant', 'merchant', true],
    ['admin', 'merchant', false],
    ['payer', 'merchant', false],
    ['merchant', 'staff', true],
    ['admin', 'staff', true],
    ['payer', 'staff', false],
    ['payer', 'payer', true],
    ['merchant', 'payer', false],
]);

it('gates routes by role', function (string $role, string $route, bool $allowed) {
    $user = User::factory()->create(['role' => $role]);
    Sanctum::actingAs($user, [$role]);

    $response = $this->getJson("/api/v1/_test/{$route}");

    $allowed
        ? $response->assertOk()
        : $response->assertForbidden()->assertJsonPath('code', 'forbidden_role');
})->with('gates');

it('refuses a token whose ability does not match the user role', function () {
    // e.g. a token minted before the user's role changed.
    Sanctum::actingAs(User::factory()->admin()->create(), ['merchant']);

    $this->getJson('/api/v1/_test/admin')->assertForbidden();
    $this->getJson('/api/v1/_test/merchant')->assertForbidden();
});

it('requires authentication', function () {
    $this->getJson('/api/v1/_test/admin')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'unauthenticated');
});
