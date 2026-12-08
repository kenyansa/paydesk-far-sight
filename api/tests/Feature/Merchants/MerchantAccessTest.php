<?php

use App\Models\Merchant;
use App\Models\User;
use App\Modules\Merchants\Enums\MerchantStatus;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

/*
 * MerchantPolicy ownership and the merchant.active gate on payment routes.
 */
beforeEach(function () {
    Route::prefix('api/v1/_test')->middleware(['auth:sanctum', 'role:merchant', 'merchant.active'])
        ->get('/payments', fn () => 'ok');
});

it('lets only active merchants through merchant.active', function (MerchantStatus $status, bool $allowed) {
    actingAsMerchant(Merchant::factory()->status($status)->create());

    $response = $this->getJson('/api/v1/_test/payments');

    $allowed
        ? $response->assertOk()
        : $response->assertForbidden()->assertJsonPath('code', 'merchant_not_active');
})->with([
    [MerchantStatus::Draft, false],
    [MerchantStatus::Submitted, false],
    [MerchantStatus::UnderReview, false],
    [MerchantStatus::Rejected, false],
    [MerchantStatus::Suspended, false],
    [MerchantStatus::Active, true],
]);

it('scopes merchants to their owner, and lets admins see all', function () {
    $mine = Merchant::factory()->create();
    $theirs = Merchant::factory()->create();
    $admin = User::factory()->admin()->create();

    expect(Gate::forUser($mine->user)->allows('view', $mine))->toBeTrue()
        ->and(Gate::forUser($mine->user)->allows('view', $theirs))->toBeFalse()
        ->and(Gate::forUser($mine->user)->allows('update', $theirs))->toBeFalse()
        ->and(Gate::forUser($mine->user)->allows('review', $mine))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('view', $theirs))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('review', $theirs))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('update', $theirs))->toBeFalse();
});

it('only ever shows a merchant their own profile', function () {
    $mine = actingAsMerchant(Merchant::factory()->create());
    Merchant::factory()->create();

    $this->getJson('/api/v1/merchant')->assertJsonPath('merchant.id', $mine->id);

    // Admin-only detail route is not reachable with a merchant token.
    Sanctum::actingAs($mine->user, ['merchant']);
    $this->getJson('/api/v1/admin/merchants/'.$mine->id)->assertForbidden();
});
