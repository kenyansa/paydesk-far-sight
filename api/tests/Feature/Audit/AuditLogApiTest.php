<?php

use App\Models\Merchant;
use App\Models\Payment;
use App\Modules\Audit\AuditLogger;
use Illuminate\Support\Carbon;

/*
 * GET /admin/audit-logs: filters, short entity names, admin only.
 */
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-08 09:00:00', 'UTC'));
    $this->admin = actingAsAdmin();
    $this->payment = Payment::factory()->create();
    $audit = app(AuditLogger::class);
    $audit->log('payment.created', $this->payment, after: ['amount' => 10]);
    $audit->log('payment.success', $this->payment, before: ['status' => 'pending'], after: ['status' => 'success'], system: true);
    $audit->log('kyc.approved', $this->payment->merchant);
});

it('lists newest first with actors, short entity names and the action list', function () {
    $this->getJson('/api/v1/admin/audit-logs')
        ->assertOk()
        ->assertJsonPath('data.0.action', 'kyc.approved')
        ->assertJsonPath('data.0.entity_type', 'merchant')
        ->assertJsonPath('data.0.actor.id', $this->admin->id)
        ->assertJsonPath('data.1.actor', null) // system step
        ->assertJsonPath('data.1.before', ['status' => 'pending'])
        ->assertJsonPath('meta.total', 3)
        ->assertJson(['actions' => ['kyc.approved', 'payment.created', 'payment.success']]);
});

it('filters by action prefix, exact action, entity, actor and day', function () {
    $this->getJson('/api/v1/admin/audit-logs?action=payment.')->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/admin/audit-logs?action=payment.success')->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/admin/audit-logs?entity_type=payment&entity_id={$this->payment->id}")->assertJsonCount(2, 'data');
    $this->getJson("/api/v1/admin/audit-logs?actor_id={$this->admin->id}")->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/admin/audit-logs?from=2026-12-09')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/admin/audit-logs?entity_type=App\\Models\\Payment')->assertStatus(422);
});

it('is admin only', function () {
    actingAsMerchant(Merchant::factory()->active()->create());

    $this->getJson('/api/v1/admin/audit-logs')->assertForbidden();
});
