<?php

namespace App\Modules\Kyc\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\KycDocument;
use App\Models\Merchant;
use App\Modules\Auth\Http\Resources\UserResource;
use App\Modules\Kyc\Enums\KycDocumentStatus;
use App\Modules\Kyc\Http\Resources\KycDocumentResource;
use App\Modules\Kyc\KycChecklist;
use App\Modules\Kyc\Services\KycReviewService;
use App\Modules\Merchants\Enums\MerchantStatus;
use App\Modules\Merchants\Http\Resources\MerchantResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Admin KYC review (role:admin), spec §5 "Admin". */
class AdminKycController extends Controller
{
    public function __construct(private readonly KycReviewService $review) {}

    /**
     * GET /admin/kyc/queue?status=&page=&per_page=
     * Merchants waiting for review, oldest submission first.
     */
    public function queue(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::in([MerchantStatus::Submitted->value, MerchantStatus::UnderReview->value])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        // Submission time comes from the audit trail (latest kyc.submitted row).
        $submittedAt = AuditLog::query()
            ->selectRaw('max(created_at)')
            ->where('action', 'kyc.submitted')
            ->where('entity_type', (new Merchant)->getMorphClass())
            ->whereColumn('entity_id', 'merchants.id');

        $page = Merchant::query()
            ->select('merchants.*') // before withCount, which adds its own column
            ->selectSub($submittedAt, 'submitted_at')
            ->with('user')
            ->withCount('kycDocuments')
            ->whereIn('status', isset($data['status'])
                ? [$data['status']]
                : [MerchantStatus::Submitted, MerchantStatus::UnderReview])
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->paginate($data['per_page'] ?? 20);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Merchant $m) => [
                ...(new MerchantResource($m))->resolve($request),
                'owner' => ['name' => $m->user->name, 'email' => $m->user->email],
                'documents_count' => $m->kyc_documents_count,
                'submitted_at' => $m->submitted_at ? Carbon::parse($m->submitted_at)->toIso8601String() : null,
            ]),
            'meta' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    /** GET /admin/merchants/{merchant} → { merchant, owner, checklist, documents } */
    public function show(Merchant $merchant): JsonResponse
    {
        Gate::authorize('view', $merchant);

        return $this->detail($merchant);
    }

    /** POST /admin/kyc/documents/{document}/decision { decision, reason? } → { document } */
    public function decide(Request $request, KycDocument $document): JsonResponse
    {
        Gate::authorize('review', $document->merchant);

        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'reason' => ['required_if:decision,rejected', 'nullable', 'string', 'max:1000'],
        ]);

        $document = $this->review->decideDocument(
            $document, KycDocumentStatus::from($data['decision']), $data['reason'] ?? null, $request->user(),
        );

        return response()->json(['document' => new KycDocumentResource($document)]);
    }

    /** POST /admin/merchants/{merchant}/approve */
    public function approve(Request $request, Merchant $merchant): JsonResponse
    {
        Gate::authorize('review', $merchant);

        return $this->detail($this->review->approve($merchant, $request->user()));
    }

    /** POST /admin/merchants/{merchant}/reject { reason } */
    public function reject(Request $request, Merchant $merchant): JsonResponse
    {
        Gate::authorize('review', $merchant);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        return $this->detail($this->review->reject($merchant, $data['reason'], $request->user()));
    }

    /** POST /admin/merchants/{merchant}/suspend { reason } */
    public function suspend(Request $request, Merchant $merchant): JsonResponse
    {
        Gate::authorize('review', $merchant);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        return $this->detail($this->review->suspend($merchant, $data['reason'], $request->user()));
    }

    private function detail(Merchant $merchant): JsonResponse
    {
        $merchant->refresh();

        return response()->json([
            'merchant' => new MerchantResource($merchant),
            'owner' => new UserResource($merchant->user),
            'checklist' => KycChecklist::for($merchant),
            'reviewed_at' => $merchant->reviewed_at?->toIso8601String(),
        ]);
    }
}
