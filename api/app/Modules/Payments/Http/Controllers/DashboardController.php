<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Merchants\Http\Controllers\MerchantController;
use App\Modules\Payments\Http\Resources\PaymentResource;
use App\Modules\Payments\Services\DashboardSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /dashboard/summary (role:merchant, merchant.active). */
class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardSummary $summary): JsonResponse
    {
        $merchant = MerchantController::current($request);

        return response()->json(['data' => [
            ...$summary->for($merchant),
            'recent' => PaymentResource::collection(
                $merchant->payments()->latest('created_at')->latest('id')->limit(5)->get(),
            )->resolve(),
        ]]);
    }
}
