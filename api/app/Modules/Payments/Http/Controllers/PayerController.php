<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\Payment;
use App\Models\User;
use App\Modules\Merchants\Enums\MerchantStatus;
use App\Modules\Payments\Http\Resources\PaymentResource;
use App\Modules\Payments\Services\PaymentService;
use App\Support\ApiException;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Mobile app endpoints (role:payer). A payer pays from the phone number on
 * their account, and only ever sees payments made with that number.
 */
class PayerController extends Controller
{
    /** GET /public/merchants?q=: active merchants a payer can pay. */
    public function merchants(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['sometimes', 'string', 'max:100']]);

        $merchants = Merchant::query()
            ->where('status', MerchantStatus::Active)
            ->when($data['q'] ?? null, fn ($q, $term) => $q->where('business_name', 'ilike', '%'.addcslashes($term, '%_\\').'%'))
            ->orderBy('business_name')
            ->limit(20)
            ->get(['id', 'business_name', 'type']);

        return response()->json(['data' => $merchants->map(fn (Merchant $m) => [
            'id' => $m->id,
            'business_name' => $m->business_name,
            'type' => $m->type->value,
        ])]);
    }

    /**
     * POST /pay { merchant_id, amount, reference?, description? } (Idempotency-Key) → 202 { data }.
     *
     * The payer's key is stored as payer:{user id}:{key}, so it can never
     * collide with the merchant's own keys. Without a reference, one is
     * derived from the key, so a replay of the same request matches.
     */
    public function pay(Request $request, PaymentService $payments): JsonResponse
    {
        $data = $request->validate([
            'merchant_id' => ['required', 'integer'],
            'amount' => ['required', 'integer', 'min:1', 'max:250000'],
            'reference' => ['nullable', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $merchant = Merchant::find($data['merchant_id']) ?? throw new ApiException(__('Merchant not found.'), 'not_found', 404);
        if (! $merchant->isActive()) {
            throw new ApiException(__('This merchant cannot accept payments right now.'), 'merchant_not_active', 403);
        }

        /** @var User $payer */
        $payer = $request->user();
        $key = (string) $request->header('Idempotency-Key');

        [$payment, $replayed] = $payments->create($merchant, [
            'amount' => $data['amount'],
            'payer_phone' => $payer->phone,
            'reference' => $data['reference'] ?? 'APP-'.strtoupper(substr(hash('sha256', $payer->id.'|'.$key), 0, 8)),
            'description' => $data['description'] ?? null,
        ], "payer:{$payer->id}:{$key}", $payer);

        return PaymentController::accepted($payment->load('merchant'), $replayed);
    }

    /** GET /pay/{id}: status polling, own phone only. */
    public function show(Request $request, int $id): PaymentResource
    {
        $payment = $this->own($request)->with(['events', 'merchant'])->findOrFail($id);

        return new PaymentResource($payment);
    }

    /** GET /pay/history?page=&per_page= */
    public function history(Request $request): JsonResponse
    {
        $data = $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        $page = $this->own($request)->with('merchant')
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($data['per_page'] ?? 20);

        return Pagination::json($page, PaymentResource::class);
    }

    private function own(Request $request)
    {
        return Payment::query()->where('payer_phone', $request->user()->phone);
    }
}
