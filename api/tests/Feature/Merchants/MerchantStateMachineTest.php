<?php

use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\User;
use App\Modules\Merchants\Enums\MerchantStatus as S;
use App\Modules\Merchants\Services\MerchantStateMachine;
use App\Support\ApiException;

/*
 * Merchant state machine (CLAUDE.md):
 * draft → submitted → under_review → active | rejected; rejected → submitted;
 * any non-suspended status → suspended.
 */
$allowed = [
    ['draft', 'submitted'], ['draft', 'suspended'],
    ['submitted', 'under_review'], ['submitted', 'suspended'],
    ['under_review', 'active'], ['under_review', 'rejected'], ['under_review', 'suspended'],
    ['rejected', 'submitted'], ['rejected', 'suspended'],
    ['active', 'suspended'],
];

it('allows exactly the documented transitions', function () use ($allowed) {
    foreach (S::cases() as $from) {
        foreach (S::cases() as $to) {
            $expected = in_array([$from->value, $to->value], $allowed, true);
            expect(MerchantStateMachine::canTransition($from, $to))
                ->toBe($expected, "{$from->value} → {$to->value}");
        }
    }
});

it('moves the merchant and writes one audit row', function () {
    $admin = User::factory()->admin()->create();
    $merchant = Merchant::factory()->status(S::UnderReview)->create();

    app(MerchantStateMachine::class)->transition($merchant, S::Rejected, $admin, [
        'rejection_reason' => 'Blurry ID',
        'reviewed_by' => $admin->id,
    ]);

    expect($merchant->status)->toBe(S::Rejected)
        ->and($merchant->fresh()->status)->toBe(S::Rejected)
        ->and($merchant->fresh()->rejection_reason)->toBe('Blurry ID');

    $log = AuditLog::where('action', 'kyc.rejected')->sole();
    expect($log->actor_id)->toBe($admin->id)
        ->and($log->entity_id)->toBe($merchant->id)
        ->and($log->before['status'])->toBe('under_review')
        ->and($log->after['status'])->toBe('rejected')
        ->and($log->after['rejection_reason'])->toBe('Blurry ID');
});

it('refuses a forbidden transition with 409 and changes nothing', function () {
    $merchant = Merchant::factory()->create(); // draft

    expect(fn () => app(MerchantStateMachine::class)->transition($merchant, S::Active, null))
        ->toThrow(fn (ApiException $e) => expect($e->errorCode)->toBe('invalid_transition')
            ->and($e->status)->toBe(409));

    expect($merchant->fresh()->status)->toBe(S::Draft)
        ->and(AuditLog::count())->toBe(0);
});

it('checks the current database status, not a stale copy', function () {
    $merchant = Merchant::factory()->status(S::UnderReview)->create();
    $stale = Merchant::find($merchant->id);

    app(MerchantStateMachine::class)->transition($merchant, S::Active, null);

    // The stale copy still says under_review, but the row is active now.
    expect(fn () => app(MerchantStateMachine::class)->transition($stale, S::Rejected, null))
        ->toThrow(ApiException::class);
    expect($merchant->fresh()->status)->toBe(S::Active);
});

it('only sets review fields along with the status', function () {
    $merchant = Merchant::factory()->create();

    expect(fn () => app(MerchantStateMachine::class)->transition($merchant, S::Submitted, null, ['business_name' => 'x']))
        ->toThrow(InvalidArgumentException::class);
});

it('keeps status out of mass assignment', function () {
    $merchant = Merchant::factory()->create();
    $merchant->fill(['status' => 'active', 'business_name' => 'New name']);

    expect($merchant->status)->toBe(S::Draft)
        ->and($merchant->business_name)->toBe('New name');
});
