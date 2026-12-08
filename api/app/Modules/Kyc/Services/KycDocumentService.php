<?php

namespace App\Modules\Kyc\Services;

use App\Models\KycDocument;
use App\Models\Merchant;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Kyc\Enums\KycDocType;
use App\Modules\Kyc\Enums\KycDocumentStatus;
use App\Modules\Kyc\Jobs\VerifyKycDocuments;
use App\Modules\Kyc\KycRequirements;
use App\Modules\Merchants\Enums\MerchantStatus;
use App\Modules\Merchants\Services\MerchantStateMachine;
use App\Support\ApiException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * The merchant's side of KYC: upload, delete, submit for review.
 *
 * Documents can only change while the merchant is in draft or rejected, and a
 * document can only be replaced or deleted while it is pending or rejected
 * (an approved document stays). One document per type: uploading a type
 * again replaces the earlier file.
 */
class KycDocumentService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly MerchantStateMachine $states,
    ) {}

    public function upload(Merchant $merchant, KycDocType $type, UploadedFile $file, User $actor): KycDocument
    {
        $this->assertEditable($merchant);

        if (! KycRequirements::isRequired($merchant->type, $type)) {
            throw new ApiException(__('Validation failed'), 'validation_error', 422, [
                'doc_type' => [__('This document is not needed for this type of merchant.')],
            ]);
        }

        // Stored under a random name: the client's file name never touches the filesystem.
        $extension = $file->guessExtension() ?: 'bin';
        $path = $this->disk()->putFileAs("merchants/{$merchant->id}", $file, Str::uuid().'.'.$extension);

        try {
            [$document, $replaced] = DB::transaction(function () use ($merchant, $type, $file, $path, $actor) {
                // Serialise uploads for one merchant (two tabs uploading the same type).
                $locked = Merchant::query()->lockForUpdate()->findOrFail($merchant->id);
                $this->assertEditable($locked);

                $existing = $locked->kycDocuments()->where('doc_type', $type)->first();
                if ($existing?->status === KycDocumentStatus::Approved) {
                    throw new ApiException(__('This document is already approved and cannot be replaced.'), 'document_locked', 409);
                }
                $existing?->delete();

                $document = $locked->kycDocuments()->create([
                    'doc_type' => $type,
                    'file_path' => $path,
                    'original_name' => Str::limit(basename($file->getClientOriginalName()), 250, ''),
                    'mime' => $file->getMimeType(),
                    'size' => $file->getSize(),
                ]);
                $document->refresh(); // status comes from the column default (pending)

                $this->audit->log('kyc.document_uploaded', $locked,
                    before: $existing ? ['document_id' => $existing->id, 'status' => $existing->status->value] : null,
                    after: ['document_id' => $document->id, 'doc_type' => $type->value, 'mime' => $document->mime, 'size' => $document->size],
                    actor: $actor,
                );

                return [$document, $existing];
            });
        } catch (Throwable $e) {
            $this->disk()->delete($path); // don't leave an orphan file behind

            throw $e;
        }

        if ($replaced !== null) {
            $this->disk()->delete($replaced->file_path);
        }

        return $document;
    }

    public function delete(Merchant $merchant, KycDocument $document, User $actor): void
    {
        DB::transaction(function () use ($merchant, $document, $actor) {
            $locked = Merchant::query()->lockForUpdate()->findOrFail($merchant->id);
            $this->assertEditable($locked);

            if ($document->status === KycDocumentStatus::Approved) {
                throw new ApiException(__('Approved documents cannot be deleted.'), 'document_locked', 409);
            }

            $document->delete();

            $this->audit->log('kyc.document_deleted', $locked,
                before: ['document_id' => $document->id, 'doc_type' => $document->doc_type->value, 'status' => $document->status->value],
                actor: $actor,
            );
        });

        $this->disk()->delete($document->file_path);
    }

    /**
     * draft|rejected → submitted, then the verification job moves it on to
     * under_review. Every required type must be uploaded and none rejected.
     */
    public function submit(Merchant $merchant, User $actor): Merchant
    {
        return DB::transaction(function () use ($merchant, $actor) {
            $locked = Merchant::query()->lockForUpdate()->findOrFail($merchant->id);
            $this->assertEditable($locked);

            $problems = $this->missingOrRejected($locked);
            if ($problems !== []) {
                throw new ApiException(__('Upload every required document before submitting.'), 'kyc_incomplete', 422, $problems);
            }

            $this->states->transition($merchant, MerchantStatus::Submitted, $actor, [
                'rejection_reason' => null,
            ]);

            VerifyKycDocuments::dispatch($merchant->id)->afterCommit();

            return $merchant;
        });
    }

    /**
     * Required types that are missing or rejected, keyed for the error shape.
     *
     * @return array<string, list<string>>
     */
    public function missingOrRejected(Merchant $merchant): array
    {
        $documents = $merchant->kycDocuments()->get()->keyBy(fn (KycDocument $d) => $d->doc_type->value);
        $problems = [];

        foreach (KycRequirements::for($merchant->type) as $type) {
            $document = $documents->get($type->value);

            if ($document === null) {
                $problems[$type->value] = [__('This document is required.')];
            } elseif ($document->status === KycDocumentStatus::Rejected) {
                $problems[$type->value] = [__('This document was rejected. Upload a new one.')];
            }
        }

        return $problems;
    }

    /** Merchants can change their KYC only before review or after a rejection. */
    public static function isEditable(Merchant $merchant): bool
    {
        return in_array($merchant->status, [MerchantStatus::Draft, MerchantStatus::Rejected], true);
    }

    private function assertEditable(Merchant $merchant): void
    {
        if (! self::isEditable($merchant)) {
            throw new ApiException(
                __('KYC documents cannot be changed while the merchant is :status.', ['status' => __('statuses.merchant.'.$merchant->status->value)]),
                'merchant_not_editable',
                409,
            );
        }
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('paydesk.kyc.disk'));
    }
}
