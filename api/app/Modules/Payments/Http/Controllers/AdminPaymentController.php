<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Modules\Payments\Http\PaymentCsv;
use App\Modules\Payments\Http\PaymentFilters;
use App\Modules\Payments\Http\Resources\PaymentResource;
use App\Modules\Payments\Services\PaymentReversalService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** All payments across merchants, export and reversal (role:admin). */
class AdminPaymentController extends Controller
{
    /** GET /admin/payments: same filters as /payments, plus merchant_id. */
    public function index(Request $request): JsonResponse
    {
        $filters = PaymentFilters::validate($request, admin: true);

        $page = PaymentFilters::apply(Payment::query()->with('merchant'), $filters)
            ->paginate($filters['per_page'] ?? 20);

        return Pagination::json($page, PaymentResource::class);
    }

    /** GET /admin/payments/export: CSV across merchants, with a merchant column. */
    public function export(Request $request): StreamedResponse
    {
        $filters = PaymentFilters::validate($request, admin: true);

        return PaymentCsv::stream(
            PaymentFilters::apply(Payment::query()->with('merchant'), $filters),
            withMerchant: true,
            filenamePrefix: 'paydesk-all-payments',
        );
    }

    /** GET /admin/payments/{payment} */
    public function show(Payment $payment): PaymentResource
    {
        return new PaymentResource($payment->load(['events', 'merchant']));
    }

    /** POST /admin/payments/{payment}/reverse { reason }: success → reversed + ledger reversal. */
    public function reverse(Request $request, Payment $payment, PaymentReversalService $reversals): PaymentResource
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        $reversals->reverse($payment, trim($data['reason']), $request->user());

        return new PaymentResource($payment->refresh()->load(['events', 'merchant']));
    }
}
