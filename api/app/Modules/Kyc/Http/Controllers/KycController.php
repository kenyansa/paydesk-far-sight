<?php

namespace App\Modules\Kyc\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Kyc\Enums\KycDocType;
use App\Modules\Kyc\Http\Requests\UploadKycDocumentRequest;
use App\Modules\Kyc\Http\Resources\KycDocumentResource;
use App\Modules\Kyc\KycChecklist;
use App\Modules\Kyc\KycRequirements;
use App\Modules\Kyc\Services\KycDocumentService;
use App\Modules\Merchants\Http\Controllers\MerchantController;
use App\Modules\Merchants\Http\Resources\MerchantResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** The merchant's KYC endpoints (role:merchant), always on their own merchant. */
class KycController extends Controller
{
    public function __construct(private readonly KycDocumentService $documents) {}

    /** GET /merchant/kyc/requirements */
    public function requirements(Request $request): JsonResponse
    {
        $merchant = MerchantController::current($request);

        return response()->json([
            'merchant_type' => $merchant->type->value,
            'documents' => array_map(fn (KycDocType $t) => $t->value, KycRequirements::for($merchant->type)),
            'accepted_mime_types' => KycRequirements::MIME_TYPES,
            'max_upload_kb' => KycRequirements::maxKilobytes(),
        ]);
    }

    /** POST /merchant/kyc/documents → 201 { document } */
    public function store(UploadKycDocumentRequest $request): JsonResponse
    {
        $merchant = MerchantController::current($request);
        Gate::authorize('update', $merchant);

        $document = $this->documents->upload(
            $merchant,
            KycDocType::from($request->validated('doc_type')),
            $request->file('file'),
            $request->user(),
        );

        return response()->json(['document' => new KycDocumentResource($document)], 201);
    }

    /** DELETE /merchant/kyc/documents/{id} → 204 */
    public function destroy(Request $request, int $document): JsonResponse
    {
        $merchant = MerchantController::current($request);
        Gate::authorize('update', $merchant);

        // Looked up through the merchant: another merchant's document is simply not found.
        $this->documents->delete($merchant, $merchant->kycDocuments()->findOrFail($document), $request->user());

        return response()->json(null, 204);
    }

    /** POST /merchant/kyc/submit → { merchant, checklist } */
    public function submit(Request $request): JsonResponse
    {
        $merchant = MerchantController::current($request);
        Gate::authorize('update', $merchant);

        $this->documents->submit($merchant, $request->user());
        $merchant->refresh(); // the verification job may already have run (sync queue)

        return response()->json([
            'merchant' => new MerchantResource($merchant),
            'checklist' => KycChecklist::for($merchant),
        ]);
    }
}
