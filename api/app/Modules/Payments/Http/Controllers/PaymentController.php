<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Modules\Merchants\Http\Controllers\MerchantController;
use App\Modules\Payments\Http\PaymentCsv;
use App\Modules\Payments\Http\PaymentFilters;
use App\Modules\Payments\Http\Requests\CreatePaymentRequest;
use App\Modules\Payments\Http\Resources\PaymentResource;
use App\Modules\Payments\Services\PaymentService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Merchant payment endpoints (role:merchant, merchant.active). */
class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    /** GET /payments?status=&from=&to=&q=&page=&per_page= */
    public function index(Request $request): JsonResponse
    {
        $filters = PaymentFilters::validate($request);
        $merchant = MerchantController::current($request);

        $page = PaymentFilters::apply($merchant->payments()->getQuery(), $filters)
            ->paginate($filters['per_page'] ?? 20);

        return Pagination::json($page, PaymentResource::class);
    }

    /** GET /payments/export: CSV of the filtered list (same filters, no paging). */
    public function export(Request $request): StreamedResponse
    {
        $filters = PaymentFilters::validate($request);
        $merchant = MerchantController::current($request);

        return PaymentCsv::stream(PaymentFilters::apply($merchant->payments()->getQuery(), $filters), withMerchant: false);
    }

    /** GET /payments/{payment}: detail with the event timeline (polled every 3 s by the UI). */
    public function show(Payment $payment): PaymentResource
    {
        Gate::authorize('view', $payment);

        return new PaymentResource($payment->load('events'));
    }

    /** POST /payments (Idempotency-Key) → 202 { data }. The STK Push is sent by a queued job. */
    public function store(CreatePaymentRequest $request): JsonResponse
    {
        [$payment, $replayed] = $this->payments->create(
            MerchantController::current($request),
            $request->validated(),
            (string) $request->header('Idempotency-Key'),
            $request->user(),
        );

        return self::accepted($payment, $replayed);
    }

    /** POST /payments/{payment}/retry (Idempotency-Key) → 202 { data } for the new payment. */
    public function retry(Request $request, Payment $payment): JsonResponse
    {
        Gate::authorize('retry', $payment);

        [$new, $replayed] = $this->payments->retry($payment, (string) $request->header('Idempotency-Key'), $request->user());

        return self::accepted($new, $replayed);
    }

    /** 202 with the payment's current state; replays are marked with a header. */
    public static function accepted(Payment $payment, bool $replayed): JsonResponse
    {
        return (new PaymentResource($payment->refresh()->load('events')))
            ->response()
            ->setStatusCode(202)
            ->header('Idempotent-Replayed', $replayed ? 'true' : 'false');
    }
}
