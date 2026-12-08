<?php

namespace App\Modules\Kyc;

use App\Models\KycDocument;
use App\Models\Merchant;
use App\Modules\Kyc\Enums\KycDocumentStatus;
use App\Modules\Kyc\Http\Resources\KycDocumentResource;
use App\Modules\Kyc\Services\KycDocumentService;

/**
 * The onboarding checklist (spec §6.2): one entry per required document,
 * with the uploaded document (signed URL included) or null, plus progress
 * counters and whether "Submit for review" should be enabled.
 */
final class KycChecklist
{
    /** @return array<string, mixed> */
    public static function for(Merchant $merchant): array
    {
        $documents = $merchant->kycDocuments()->get()->keyBy(fn (KycDocument $d) => $d->doc_type->value);
        $required = KycRequirements::for($merchant->type);

        $items = [];
        $uploaded = 0;
        $approved = 0;
        $rejected = 0;
        foreach ($required as $type) {
            $document = $documents->get($type->value);
            $uploaded += $document ? 1 : 0;
            $approved += $document?->status === KycDocumentStatus::Approved ? 1 : 0;
            $rejected += $document?->status === KycDocumentStatus::Rejected ? 1 : 0;

            $items[] = [
                'doc_type' => $type->value,
                'document' => $document ? new KycDocumentResource($document) : null,
            ];
        }

        $editable = KycDocumentService::isEditable($merchant);

        return [
            'items' => $items,
            'required_count' => count($required),
            'uploaded_count' => $uploaded,
            'approved_count' => $approved,
            'editable' => $editable,
            'can_submit' => $editable && $uploaded === count($required) && $rejected === 0,
        ];
    }
}
