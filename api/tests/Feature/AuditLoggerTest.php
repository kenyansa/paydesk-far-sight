<?php

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use Laravel\Sanctum\Sanctum;

/*
 * AuditLogger: actor, entity, before/after, request metadata, redaction.
 */
it('records actor, entity, snapshots and request metadata', function () {
    $actor = User::factory()->admin()->create();
    $subject = User::factory()->create();
    Sanctum::actingAs($actor, ['admin']);

    $this->withHeader('User-Agent', 'PestBrowser/1.0');
    $this->get('/api/v1/health'); // binds a real request (IP + user agent)

    $log = app(AuditLogger::class)->log('user.updated', $subject, ['locale' => 'en'], ['locale' => 'sw']);

    expect($log->fresh())
        ->actor_id->toBe($actor->id)
        ->entity_type->toBe(User::class)
        ->entity_id->toBe($subject->id)
        ->before->toBe(['locale' => 'en'])
        ->after->toBe(['locale' => 'sw'])
        ->ip->toBe('127.0.0.1');
});

it('redacts secrets at any depth', function () {
    $log = app(AuditLogger::class)->log('test.secret', after: [
        'password' => 'hunter2',
        'nested' => ['token' => 'abc', 'Code' => '123456', 'keep' => 'me'],
    ]);

    // toEqual, not toBe: jsonb does not keep key order.
    expect($log->fresh()->after)->toEqual([
        'password' => '[redacted]',
        'nested' => ['token' => '[redacted]', 'Code' => '[redacted]', 'keep' => 'me'],
    ]);
});

it('allows system actions without an actor', function () {
    expect(app(AuditLogger::class)->log('system.ping')->actor_id)->toBeNull();
});

it('stays append-only', function () {
    $log = app(AuditLogger::class)->log('system.ping');

    expect(fn () => $log->update(['action' => 'tampered']))->toThrow(LogicException::class);
    expect(AuditLog::count())->toBe(1);
});

it('records system steps without an actor even when a user is signed in', function () {
    Sanctum::actingAs(User::factory()->create(), ['merchant']);

    expect(app(AuditLogger::class)->log('kyc.under_review', system: true)->actor_id)->toBeNull()
        ->and(app(AuditLogger::class)->log('merchant.updated')->actor_id)->not->toBeNull();
});
