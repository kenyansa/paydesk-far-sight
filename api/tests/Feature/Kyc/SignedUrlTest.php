<?php

use App\Models\KycDocument;
use App\Modules\Kyc\Http\Resources\KycDocumentResource;
use Illuminate\Support\Facades\Storage;

/*
 * KYC files are only reachable through signed, short-lived URLs.
 */
beforeEach(function () {
    Storage::fake('kyc');
    Storage::disk('kyc')->put('merchants/1/doc.pdf', '%PDF-1.4 test');
    $this->document = KycDocument::factory()->create([
        'file_path' => 'merchants/1/doc.pdf',
        'original_name' => 'cert.pdf',
        'mime' => 'application/pdf',
    ]);
});

function relativePath(string $url): string
{
    return parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);
}

it('serves the file inline through a valid signed URL, without a token', function () {
    $url = KycDocumentResource::signedUrl($this->document, now()->addMinutes(5));

    $response = $this->get(relativePath($url))->assertOk();

    expect($response->streamedContent())->toBe('%PDF-1.4 test');
    $response->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->headers->get('Content-Disposition'))->toStartWith('inline');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('expires after the configured lifetime', function () {
    $url = KycDocumentResource::signedUrl($this->document, now()->addMinutes(config('paydesk.kyc.signed_url_ttl_minutes')));

    $this->travel(6)->minutes();

    $this->getJson(relativePath($url))
        ->assertForbidden()
        ->assertExactJson(['message' => 'This link has expired or is invalid.', 'code' => 'invalid_signature']);
});

it('rejects a tampered or missing signature', function () {
    $other = KycDocument::factory()->create();
    $url = KycDocumentResource::signedUrl($this->document, now()->addMinutes(5));

    // Same signature, different document id.
    $this->getJson(str_replace("/documents/{$this->document->id}/", "/documents/{$other->id}/", relativePath($url)))
        ->assertForbidden();
    $this->getJson("/api/v1/kyc/documents/{$this->document->id}/file")->assertForbidden();
});

it('gives clients a 5-minute link that never exposes the storage path', function () {
    actingAsMerchant($this->document->merchant);

    $item = $this->getJson('/api/v1/merchant')->json('checklist.items.0.document');

    expect($item['url'])->toStartWith(config('app.url').'/api/v1/kyc/documents/'.$this->document->id.'/file?expires=')
        ->and($item['url'])->not->toContain('merchants/1')
        ->and(now()->diffInSeconds($item['url_expires_at'], true))->toBeBetween(295, 305);
});
