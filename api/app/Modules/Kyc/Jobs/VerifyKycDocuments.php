<?php

namespace App\Modules\Kyc\Jobs;

use App\Models\KycDocument;
use App\Models\Merchant;
use App\Modules\Kyc\Enums\KycDocType;
use App\Modules\Kyc\Enums\KycDocumentStatus;
use App\Modules\Kyc\KycRequirements;
use App\Modules\Merchants\Enums\MerchantStatus;
use App\Modules\Merchants\Enums\MerchantType;
use App\Modules\Merchants\Services\MerchantStateMachine;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Simulated KYC verification (spec §3.1: real KYC services are out of scope).
 *
 * For each pending document it checks that the file exists, its type and its
 * size, then does a mock registry lookup, and writes the result to
 * verification_note for the admin. It never approves or rejects anything:
 * that stays a human decision. Finally the merchant moves submitted →
 * under_review. Running it twice is harmless: it only acts on `submitted`.
 */
class VerifyKycDocuments implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $merchantId) {}

    public function handle(MerchantStateMachine $states): void
    {
        DB::transaction(function () use ($states) {
            $merchant = Merchant::query()->lockForUpdate()->find($this->merchantId);

            if ($merchant === null || $merchant->status !== MerchantStatus::Submitted) {
                return; // already handled, or changed by an admin meanwhile
            }

            $documents = $merchant->kycDocuments()->where('status', KycDocumentStatus::Pending)->get();

            foreach ($documents as $document) {
                $document->forceFill(['verification_note' => $this->check($merchant, $document)])->save();
            }

            $states->transition($merchant, MerchantStatus::UnderReview, actor: null, context: [
                'verified_documents' => $documents->count(),
            ]);
        });
    }

    private function check(Merchant $merchant, KycDocument $document): string
    {
        $disk = Storage::disk((string) config('paydesk.kyc.disk'));

        if (! $disk->exists($document->file_path)) {
            return 'Check failed: the file is missing from storage.';
        }
        if (! in_array($document->mime, KycRequirements::MIME_TYPES, true)) {
            return "Check failed: unsupported file type {$document->mime}.";
        }
        if ($document->size > KycRequirements::maxKilobytes() * 1024) {
            return 'Check failed: the file is larger than allowed.';
        }

        return 'File type and size OK. '.$this->registryLookup($merchant, $document->doc_type);
    }

    /** Mock registry (no real service is called). Deterministic, so demos are repeatable. */
    private function registryLookup(Merchant $merchant, KycDocType $type): string
    {
        return match (true) {
            $type === KycDocType::BusinessCert => $merchant->registration_no
                ? "Simulated business registry: {$merchant->registration_no} found, status Registered."
                : 'Simulated business registry: no registration number on file.',
            $type === KycDocType::KraPin => preg_match('/^[A-Z]\d{9}[A-Z]$/', (string) $merchant->kra_pin)
                ? "Simulated KRA lookup: PIN {$merchant->kra_pin} is valid and active."
                : 'Simulated KRA lookup: PIN format is invalid.',
            $type === KycDocType::EntityId || $type === KycDocType::AuthLetter => $merchant->type === MerchantType::Government && $merchant->entity_code
                ? "Simulated public-entity register: {$merchant->entity_code} ({$merchant->department}) found."
                : 'Simulated public-entity register: entity code not found.',
            default => 'Simulated ID check: national ID document received; manual comparison required.',
        };
    }
}
