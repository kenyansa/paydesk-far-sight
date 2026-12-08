<?php

namespace Database\Factories;

use App\Models\KycDocument;
use App\Models\Merchant;
use App\Modules\Kyc\Enums\KycDocType;
use App\Modules\Kyc\Enums\KycDocumentStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Metadata only: no file is written to the kyc disk. Tests that need a real
 * file should use Storage::fake() and UploadedFile::fake().
 *
 * @extends Factory<KycDocument>
 */
class KycDocumentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'merchant_id' => Merchant::factory(),
            'doc_type' => KycDocType::BusinessCert,
            'file_path' => 'merchants/0/'.fake()->uuid().'.pdf',
            'original_name' => 'document.pdf',
            'mime' => 'application/pdf',
            'size' => fake()->numberBetween(50_000, 2_000_000),
            'status' => KycDocumentStatus::Pending,
        ];
    }

    public function type(KycDocType $type): static
    {
        return $this->state(fn () => ['doc_type' => $type]);
    }

    public function status(KycDocumentStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }
}
