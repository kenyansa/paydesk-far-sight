<?php

namespace App\Modules\Kyc\Services;

use App\Models\KycDocument;
use App\Models\Merchant;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Kyc\Enums\KycDocumentStatus;
use App\Modules\Kyc\KycRequirements;
use App\Modules\Merchants\Enums\MerchantStatus;
use App\Modules\Merchants\Mail\MerchantDecisionMail;
use App\Modules\Merchants\Services\MerchantStateMachine;
use App\Modules\Notifications\MailNotifier;
use App\Support\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * The admin's side of KYC (spec §3.1): per-document decisions, then an
 * overall approve or reject, plus suspension. The merchant is emailed on
 * every overall decision.
 */
class KycReviewService
{
    public function __construct(
        private readonly MerchantStateMachine $states,
        private readonly AuditLogger $audit,
        private readonly MailNotifier $notifier,
    ) {}

    /** Approve or reject one document. Only while the merchant is under review. */
    public function decideDocument(KycDocument $document, KycDocumentStatus $decision, ?string $reason, User $admin): KycDocument
    {
        if ($decision === KycDocumentStatus::Pending) {
            throw new \InvalidArgumentException('A decision is approved or rejected.');
        }

        return DB::transaction(function () use ($document, $decision, $reason, $admin) {
            $merchant = Merchant::query()->lockForUpdate()->findOrFail($document->merchant_id);
            $this->assertUnderReview($merchant);

            $document->refresh();
            $before = ['status' => $document->status->value, 'reject_reason' => $document->reject_reason];

            $document->forceFill([
                'status' => $decision,
                'reject_reason' => $decision === KycDocumentStatus::Rejected ? $reason : null,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ])->save();

            $this->audit->log("kyc.document_{$decision->value}", $document, $before, [
                'status' => $decision->value,
                'reject_reason' => $document->reject_reason,
                'merchant_id' => $merchant->id,
                'doc_type' => $document->doc_type->value,
            ], $admin);

            return $document;
        });
    }

    /** under_review → active. Every required document must be approved first. */
    public function approve(Merchant $merchant, User $admin): Merchant
    {
        return DB::transaction(function () use ($merchant, $admin) {
            $locked = Merchant::query()->lockForUpdate()->findOrFail($merchant->id);
            $this->assertUnderReview($locked);

            $approved = $locked->kycDocuments()->where('status', KycDocumentStatus::Approved)
                ->pluck('doc_type')->map->value->all();
            $notApproved = array_values(array_filter(
                KycRequirements::for($locked->type),
                fn ($type) => ! in_array($type->value, $approved, true),
            ));

            if ($notApproved !== []) {
                $errors = [];
                foreach ($notApproved as $type) {
                    $errors[$type->value] = [__('Approve this document first.')];
                }
                throw new ApiException(__('Approve every required document before approving the merchant.'), 'kyc_documents_not_approved', 422, $errors);
            }

            $this->states->transition($merchant, MerchantStatus::Active, $admin, [
                'rejection_reason' => null,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            $this->notify($merchant, 'approved');

            return $merchant;
        });
    }

    /** under_review → rejected, with a reason the merchant sees. */
    public function reject(Merchant $merchant, string $reason, User $admin): Merchant
    {
        return DB::transaction(function () use ($merchant, $reason, $admin) {
            $this->states->transition($merchant, MerchantStatus::Rejected, $admin, [
                'rejection_reason' => $reason,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            $this->notify($merchant, 'rejected', $reason);

            return $merchant;
        });
    }

    /** Any status → suspended (admin only). Payments stop at once (merchant.active). */
    public function suspend(Merchant $merchant, string $reason, User $admin): Merchant
    {
        return DB::transaction(function () use ($merchant, $reason, $admin) {
            $this->states->transition($merchant, MerchantStatus::Suspended, $admin, context: ['reason' => $reason]);

            $this->notify($merchant, 'suspended', $reason);

            return $merchant;
        });
    }

    private function notify(Merchant $merchant, string $decision, ?string $reason = null): void
    {
        $owner = $merchant->user()->firstOrFail();

        $this->notifier->send($owner, new MerchantDecisionMail($merchant->business_name, $decision, $reason),
            "kyc_{$decision}", ['merchant_id' => $merchant->id, 'reason' => $reason]);
    }

    private function assertUnderReview(Merchant $merchant): void
    {
        if ($merchant->status !== MerchantStatus::UnderReview) {
            throw new ApiException(
                __('KYC decisions need the merchant to be under review (it is :status).', ['status' => __('statuses.merchant.'.$merchant->status->value)]),
                'merchant_not_under_review',
                409,
            );
        }
    }
}
