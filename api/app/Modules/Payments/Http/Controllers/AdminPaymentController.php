<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Modules\Payments\Http\PaymentFilters;
use App\Modules\Payments\Http\Resources\PaymentResource;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** All payments across merchants (role:admin). */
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

    /** GET /admin/payments/{payment} */
    public function show(Payment $payment): PaymentResource
    {
        return new PaymentResource($payment->load(['events', 'merchant']));
    }
}
