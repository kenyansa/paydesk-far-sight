<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\LedgerEntry;
use App\Modules\Merchants\Http\Controllers\MerchantController;
use App\Modules\Payments\Enums\LedgerEntryType;
use App\Modules\Payments\Http\Resources\LedgerEntryResource;
use App\Modules\Payments\Services\LedgerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /ledger: the merchant's ledger, newest first, with the current balance
 * and credit/reversal totals. Read-only (entries are append-only).
 * Settlement to a bank is out of scope; the balance is what would be paid out.
 */
class LedgerController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $merchant = MerchantController::current($request);

        $entries = LedgerEntry::query()
            ->where('merchant_id', $merchant->id)
            ->with('payment')
            ->orderByDesc('id')
            ->paginate($data['per_page'] ?? 20);

        $totals = LedgerEntry::query()
            ->where('merchant_id', $merchant->id)
            ->selectRaw('type, count(*) as count, coalesce(sum(amount), 0) as amount')
            ->groupBy('type')
            ->get()
            ->keyBy(fn ($row) => $row->type->value);

        $total = fn (LedgerEntryType $type) => [
            'amount' => abs((int) ($totals[$type->value]->amount ?? 0)),
            'count' => (int) ($totals[$type->value]->count ?? 0),
        ];

        return response()->json([
            'data' => LedgerEntryResource::collection($entries->getCollection())->resolve(),
            'meta' => [
                'current_page' => $entries->currentPage(),
                'per_page' => $entries->perPage(),
                'total' => $entries->total(),
                'last_page' => $entries->lastPage(),
            ],
            'summary' => [
                'currency' => 'KES',
                'balance' => LedgerService::balance($merchant->id),
                'credits' => $total(LedgerEntryType::Credit),
                'reversals' => $total(LedgerEntryType::Reversal),
            ],
        ]);
    }
}
