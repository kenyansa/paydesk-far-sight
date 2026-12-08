<?php

use App\Models\AuditLog;
use App\Models\KycDocument;
use App\Models\Merchant;
use App\Modules\Kyc\Enums\KycDocumentStatus;
use App\Modules\Kyc\Jobs\VerifyKycDocuments;
use App\Modules\Merchants\Enums\MerchantStatus;
use App\Modules\Merchants\Services\MerchantStateMachine;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/*
 * The merchant's side of onboarding: profile, checklist, uploads, submit (spec §3.1).
 */
beforeEach(function () {
    Storage::fake('kyc');
    $this->merchant = actingAsMerchant(Merchant::factory()->create());
});

function uploadAll(): void
{
    foreach (['business_cert', 'kra_pin', 'national_id'] as $type) {
        test()->post('/api/v1/merchant/kyc/documents', ['doc_type' => $type, 'file' => fakePdf("{$type}.pdf")], ['Accept' => 'application/json'])
            ->assertCreated();
    }
}

it('shows the profile with an empty checklist', function () {
    $this->getJson('/api/v1/merchant')
        ->assertOk()
        ->assertJsonPath('merchant.status', 'draft')
        ->assertJsonPath('checklist.required_count', 3)
        ->assertJsonPath('checklist.uploaded_count', 0)
        ->assertJsonPath('checklist.can_submit', false)
        ->assertJsonPath('checklist.items.0.doc_type', 'business_cert')
        ->assertJsonPath('checklist.items.0.document', null);
});

it('lists the required documents per merchant type', function () {
    $this->getJson('/api/v1/merchant/kyc/requirements')
        ->assertOk()
        ->assertJsonPath('documents', ['business_cert', 'kra_pin', 'national_id']);

    actingAsMerchant(Merchant::factory()->government()->create());
    $this->getJson('/api/v1/merchant/kyc/requirements')
        ->assertJsonPath('documents', ['auth_letter', 'entity_id', 'national_id']);
});

it('updates draft details, only with fields for its type', function () {
    $this->patchJson('/api/v1/merchant', ['business_name' => 'Renamed Ltd', 'kra_pin' => 'a123456789b'])
        ->assertOk()
        ->assertJsonPath('merchant.business_name', 'Renamed Ltd')
        ->assertJsonPath('merchant.kra_pin', 'A123456789B');

    expect(AuditLog::where('action', 'merchant.updated')->sole()->after)->toHaveKey('business_name');

    $this->patchJson('/api/v1/merchant', ['entity_code' => 'GOV-1', 'type' => 'government', 'status' => 'active'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['entity_code', 'type']);

    expect($this->merchant->fresh()->status)->toBe(MerchantStatus::Draft);
});

it('refuses profile edits once submitted', function () {
    $merchant = actingAsMerchant(Merchant::factory()->status(MerchantStatus::UnderReview)->create());

    $this->patchJson('/api/v1/merchant', ['business_name' => 'Too late'])
        ->assertStatus(409)
        ->assertJsonPath('code', 'merchant_not_editable');

    expect($merchant->fresh()->business_name)->not->toBe('Too late');
});

it('uploads a document to the private disk under a random name', function () {
    $response = $this->post('/api/v1/merchant/kyc/documents', [
        'doc_type' => 'kra_pin',
        'file' => fakePdf('../../etc/passwd.pdf'),
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('document.doc_type', 'kra_pin')
        ->assertJsonPath('document.status', 'pending')
        ->assertJsonPath('document.original_name', 'passwd.pdf')
        ->assertJsonMissingPath('document.file_path');

    $document = KycDocument::sole();
    expect($document->file_path)->toMatch('#^merchants/'.$this->merchant->id.'/[0-9a-f-]{36}\.pdf$#');
    Storage::disk('kyc')->assertExists($document->file_path);
    expect($response->json('document.url'))->toContain('signature=');
    expect(AuditLog::where('action', 'kyc.document_uploaded')->exists())->toBeTrue();
});

it('validates file type, size and document type', function () {
    $this->post('/api/v1/merchant/kyc/documents', [
        'doc_type' => 'kra_pin',
        'file' => UploadedFile::fake()->create('script.exe', 10, 'application/x-msdownload'),
    ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('file');

    $this->post('/api/v1/merchant/kyc/documents', [
        'doc_type' => 'kra_pin',
        'file' => fakePdf('huge.pdf', 6000),
    ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('file');

    // A private business does not upload a government authorisation letter.
    $this->post('/api/v1/merchant/kyc/documents', [
        'doc_type' => 'auth_letter',
        'file' => fakePdf(),
    ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('doc_type');

    expect(KycDocument::count())->toBe(0);
    expect(Storage::disk('kyc')->allFiles())->toBe([]);
});

it('replaces an earlier upload of the same type and deletes its file', function () {
    $this->post('/api/v1/merchant/kyc/documents', ['doc_type' => 'kra_pin', 'file' => fakePdf('old.pdf')], ['Accept' => 'application/json']);
    $old = KycDocument::sole();

    $this->post('/api/v1/merchant/kyc/documents', ['doc_type' => 'kra_pin', 'file' => UploadedFile::fake()->create('new.png', 80, 'image/png')], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('document.mime', 'image/png');

    expect(KycDocument::sole()->id)->not->toBe($old->id);
    Storage::disk('kyc')->assertMissing($old->file_path);
});

it('deletes a pending document but not an approved one', function () {
    $this->post('/api/v1/merchant/kyc/documents', ['doc_type' => 'kra_pin', 'file' => fakePdf()], ['Accept' => 'application/json']);
    $document = KycDocument::sole();

    $this->deleteJson("/api/v1/merchant/kyc/documents/{$document->id}")->assertNoContent();
    Storage::disk('kyc')->assertMissing($document->file_path);
    expect(AuditLog::where('action', 'kyc.document_deleted')->exists())->toBeTrue();

    $approved = KycDocument::factory()->for($this->merchant)->status(KycDocumentStatus::Approved)->create();
    $this->deleteJson("/api/v1/merchant/kyc/documents/{$approved->id}")
        ->assertStatus(409)
        ->assertJsonPath('code', 'document_locked');
});

it('cannot touch another merchant\'s documents', function () {
    $other = KycDocument::factory()->create();

    $this->deleteJson("/api/v1/merchant/kyc/documents/{$other->id}")->assertNotFound();
    expect($other->fresh())->not->toBeNull();
});

it('refuses to submit until every required document is uploaded', function () {
    $this->post('/api/v1/merchant/kyc/documents', ['doc_type' => 'kra_pin', 'file' => fakePdf()], ['Accept' => 'application/json']);

    $this->postJson('/api/v1/merchant/kyc/submit')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'kyc_incomplete')
        ->assertJsonValidationErrors(['business_cert', 'national_id']);

    expect($this->merchant->fresh()->status)->toBe(MerchantStatus::Draft);
});

it('submits, queues verification, and locks the documents', function () {
    Queue::fake();
    uploadAll();

    $this->postJson('/api/v1/merchant/kyc/submit')
        ->assertOk()
        ->assertJsonPath('merchant.status', 'submitted')
        ->assertJsonPath('checklist.editable', false)
        ->assertJsonPath('checklist.can_submit', false);

    Queue::assertPushed(VerifyKycDocuments::class, fn ($job) => $job->merchantId === $this->merchant->id);
    expect(AuditLog::where('action', 'kyc.submitted')->exists())->toBeTrue();

    $this->post('/api/v1/merchant/kyc/documents', ['doc_type' => 'kra_pin', 'file' => fakePdf()], ['Accept' => 'application/json'])
        ->assertStatus(409)
        ->assertJsonPath('code', 'merchant_not_editable');
});

it('runs the simulated verification and moves to under_review', function () {
    uploadAll(); // sync queue in tests: the job runs right after submit commits

    $this->postJson('/api/v1/merchant/kyc/submit')->assertOk()->assertJsonPath('merchant.status', 'under_review');

    $notes = KycDocument::pluck('verification_note', 'doc_type');
    expect($notes['business_cert'])->toContain('Simulated business registry')
        ->and($notes['kra_pin'])->toContain('Simulated KRA lookup')
        ->and(KycDocument::where('status', '!=', 'pending')->count())->toBe(0);

    $log = AuditLog::where('action', 'kyc.under_review')->sole();
    expect($log->actor_id)->toBeNull(); // system step
});

it('notes failed checks without deciding anything', function () {
    KycDocument::factory()->for($this->merchant)->create(['file_path' => 'merchants/missing.pdf']);
    $merchant = Merchant::factory()->status(MerchantStatus::Submitted)->create();
    $doc = KycDocument::factory()->for($merchant)->create(['file_path' => 'merchants/gone.pdf']);

    (new VerifyKycDocuments($merchant->id))->handle(app(MerchantStateMachine::class));

    expect($doc->fresh()->verification_note)->toBe('Check failed: the file is missing from storage.')
        ->and($doc->fresh()->status)->toBe(KycDocumentStatus::Pending)
        ->and($merchant->fresh()->status)->toBe(MerchantStatus::UnderReview);
});

it('ignores a verification job for a merchant that is no longer submitted', function () {
    $merchant = Merchant::factory()->status(MerchantStatus::Active)->create();

    (new VerifyKycDocuments($merchant->id))->handle(app(MerchantStateMachine::class));

    expect($merchant->fresh()->status)->toBe(MerchantStatus::Active)
        ->and(AuditLog::count())->toBe(0);
});

it('keeps merchant endpoints away from admins and payers', function () {
    actingAsAdmin();
    $this->getJson('/api/v1/merchant')->assertForbidden()->assertJsonPath('code', 'forbidden_role');
});
