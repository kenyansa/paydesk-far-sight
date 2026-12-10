<?php

use App\Models\KycDocument;
use Illuminate\Support\Facades\Storage;

/*
 * kyc:restore-missing-files (temporary-disk hosts): missing PDFs get a
 * placeholder, existing files and images are left alone, rows never change.
 */
it('replaces only missing PDFs with a labelled placeholder', function () {
    Storage::fake('kyc');
    Storage::disk('kyc')->put('kept.pdf', '%PDF-1.4 original');
    $kept = KycDocument::factory()->create(['file_path' => 'kept.pdf', 'mime' => 'application/pdf']);
    $lost = KycDocument::factory()->create(['file_path' => 'lost.pdf', 'mime' => 'application/pdf']);
    $image = KycDocument::factory()->create(['file_path' => 'lost.jpg', 'mime' => 'image/jpeg']);
    $before = $lost->fresh()->toArray();

    $this->artisan('kyc:restore-missing-files')
        ->expectsOutput('Restored 1 missing KYC file(s) with placeholders.')
        ->assertSuccessful();

    $disk = Storage::disk('kyc');
    expect($disk->get('kept.pdf'))->toBe('%PDF-1.4 original')
        ->and($disk->get('lost.pdf'))->toStartWith('%PDF-1.4')->toContain('original file cleared')
        ->and($disk->exists('lost.jpg'))->toBeFalse()
        ->and($lost->fresh()->toArray())->toBe($before);
});
