<?php

use App\Models\AuditLog;
use App\Models\KycDocument;
use App\Models\Merchant;
use App\Modules\Kyc\Enums\KycDocType;
use App\Modules\Merchants\Enums\MerchantStatus;
use App\Modules\Merchants\Mail\MerchantDecisionMail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/*
 * Admin KYC review: queue, per-document decisions, approve/reject/suspend,
 * decision emails, and the rejected → resubmit loop (spec §3.1).
 */
beforeEach(function () {
    Storage::fake('kyc');
    Mail::fake();
    $this->merchant = Merchant::factory()->status(MerchantStatus::UnderReview)->create();
    foreach ([KycDocType::BusinessCert, KycDocType::KraPin, KycDocType::NationalId] as $type) {
        KycDocument::factory()->for($this->merchant)->type($type)->create();
    }
    $this->admin = actingAsAdmin();
});

function decideAll(Merchant $merchant, string $decision = 'approved'): void
{
    foreach ($merchant->kycDocuments as $document) {
        test()->postJson("/api/v1/admin/kyc/documents/{$document->id}/decision", [
            'decision' => $decision,
            'reason' => $decision === 'rejected' ? 'Unreadable scan' : null,
        ])->assertOk();
    }
}

it('lists submitted and under-review merchants in the queue', function () {
    Merchant::factory()->status(MerchantStatus::Submitted)->create();
    Merchant::factory()->active()->create();
    Merchant::factory()->create(); // draft

    $this->getJson('/api/v1/admin/kyc/queue')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonStructure(['data' => [['id', 'status', 'business_name', 'owner' => ['name', 'email'], 'documents_count', 'submitted_at']]]);

    $this->getJson('/api/v1/admin/kyc/queue?status=under_review')
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $this->merchant->id)
        ->assertJsonPath('data.0.documents_count', 3);
});

it('shows a merchant with signed document links', function () {
    $this->getJson("/api/v1/admin/merchants/{$this->merchant->id}")
        ->assertOk()
        ->assertJsonPath('merchant.id', $this->merchant->id)
        ->assertJsonPath('owner.id', $this->merchant->user_id)
        ->assertJsonPath('checklist.uploaded_count', 3)
        ->assertJsonPath('checklist.items.0.document.url', fn ($url) => str_contains($url, 'signature='));
});

it('records per-document decisions with reasons', function () {
    $document = $this->merchant->kycDocuments()->first();

    $this->postJson("/api/v1/admin/kyc/documents/{$document->id}/decision", ['decision' => 'rejected'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('reason');

    $this->postJson("/api/v1/admin/kyc/documents/{$document->id}/decision", ['decision' => 'rejected', 'reason' => 'Expired'])
        ->assertOk()
        ->assertJsonPath('document.status', 'rejected')
        ->assertJsonPath('document.reject_reason', 'Expired');

    expect($document->fresh()->reviewed_by)->toBe($this->admin->id);
    $log = AuditLog::where('action', 'kyc.document_rejected')->sole();
    expect($log->actor_id)->toBe($this->admin->id)->and($log->before['status'])->toBe('pending');
});

it('approves only when every required document is approved', function () {
    $this->postJson("/api/v1/admin/merchants/{$this->merchant->id}/approve")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'kyc_documents_not_approved');

    decideAll($this->merchant);

    $this->postJson("/api/v1/admin/merchants/{$this->merchant->id}/approve")
        ->assertOk()
        ->assertJsonPath('merchant.status', 'active');

    $merchant = $this->merchant->fresh();
    expect($merchant->reviewed_by)->toBe($this->admin->id)->and($merchant->reviewed_at)->not->toBeNull();
    expect(AuditLog::where('action', 'kyc.approved')->where('actor_id', $this->admin->id)->exists())->toBeTrue();

    Mail::assertQueued(MerchantDecisionMail::class, fn ($mail) => $mail->decision === 'approved'
        && $mail->hasTo($merchant->user->email));
});

it('rejects with a reason, then lets the merchant fix and resubmit', function () {
    $bad = $this->merchant->kycDocuments()->where('doc_type', 'kra_pin')->first();
    $this->postJson("/api/v1/admin/kyc/documents/{$bad->id}/decision", ['decision' => 'rejected', 'reason' => 'Wrong PIN'])->assertOk();

    $this->postJson("/api/v1/admin/merchants/{$this->merchant->id}/reject", [])
        ->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->postJson("/api/v1/admin/merchants/{$this->merchant->id}/reject", ['reason' => 'KRA PIN does not match'])
        ->assertOk()
        ->assertJsonPath('merchant.status', 'rejected')
        ->assertJsonPath('merchant.rejection_reason', 'KRA PIN does not match');

    Mail::assertQueued(MerchantDecisionMail::class, fn ($mail) => $mail->decision === 'rejected'
        && $mail->reason === 'KRA PIN does not match');

    // The merchant sees the reason and cannot resubmit with the rejected document.
    actingAsMerchant($this->merchant);
    $this->getJson('/api/v1/merchant')
        ->assertJsonPath('merchant.rejection_reason', 'KRA PIN does not match')
        ->assertJsonPath('checklist.can_submit', false);
    $this->postJson('/api/v1/merchant/kyc/submit')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('kra_pin');

    // Replace it, then resubmit: back through submitted to under_review.
    $this->post('/api/v1/merchant/kyc/documents', ['doc_type' => 'kra_pin', 'file' => fakePdf('pin.pdf')], ['Accept' => 'application/json'])
        ->assertCreated();
    $this->postJson('/api/v1/merchant/kyc/submit')
        ->assertOk()
        ->assertJsonPath('merchant.status', 'under_review')
        ->assertJsonPath('merchant.rejection_reason', null);

    expect(AuditLog::where('action', 'kyc.submitted')->where('entity_id', $this->merchant->id)->count())->toBe(1);
});

it('suspends a merchant with a reason', function () {
    $active = Merchant::factory()->active()->create();

    $this->postJson("/api/v1/admin/merchants/{$active->id}/suspend", ['reason' => 'Chargeback fraud'])
        ->assertOk()
        ->assertJsonPath('merchant.status', 'suspended');

    expect(AuditLog::where('action', 'merchant.suspended')->sole()->after['reason'])->toBe('Chargeback fraud');
    Mail::assertQueued(MerchantDecisionMail::class, fn ($mail) => $mail->decision === 'suspended');

    $this->postJson("/api/v1/admin/merchants/{$active->id}/suspend", ['reason' => 'Again'])
        ->assertStatus(409)->assertJsonPath('code', 'invalid_transition');
});

it('only takes decisions while the merchant is under review', function () {
    $draft = Merchant::factory()->create();
    $document = KycDocument::factory()->for($draft)->create();

    $this->postJson("/api/v1/admin/kyc/documents/{$document->id}/decision", ['decision' => 'approved'])
        ->assertStatus(409)->assertJsonPath('code', 'merchant_not_under_review');
    $this->postJson("/api/v1/admin/merchants/{$draft->id}/approve")
        ->assertStatus(409)->assertJsonPath('code', 'merchant_not_under_review');
    $this->postJson("/api/v1/admin/merchants/{$draft->id}/reject", ['reason' => 'x'])
        ->assertStatus(409)->assertJsonPath('code', 'invalid_transition');
});

it('keeps admin endpoints away from merchants', function () {
    actingAsMerchant($this->merchant);

    $this->getJson('/api/v1/admin/kyc/queue')->assertForbidden();
    $this->postJson("/api/v1/admin/merchants/{$this->merchant->id}/approve")->assertForbidden();
    expect($this->merchant->fresh()->status)->toBe(MerchantStatus::UnderReview);
});
