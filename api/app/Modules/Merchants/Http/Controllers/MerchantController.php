<?php

namespace App\Modules\Merchants\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Kyc\KycChecklist;
use App\Modules\Kyc\Services\KycDocumentService;
use App\Modules\Merchants\Http\Requests\UpdateMerchantRequest;
use App\Modules\Merchants\Http\Resources\MerchantResource;
use App\Support\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** The signed-in merchant's own profile (role:merchant). */
class MerchantController extends Controller
{
    /** GET /merchant → { merchant, checklist } */
    public function show(Request $request): JsonResponse
    {
        $merchant = self::current($request);
        Gate::authorize('view', $merchant);

        return response()->json([
            'merchant' => new MerchantResource($merchant),
            'checklist' => KycChecklist::for($merchant),
        ]);
    }

    /** PATCH /merchant → { merchant, checklist }. Only before review or after a rejection. */
    public function update(UpdateMerchantRequest $request, AuditLogger $audit): JsonResponse
    {
        $merchant = self::current($request);
        Gate::authorize('update', $merchant);

        if (! KycDocumentService::isEditable($merchant)) {
            throw new ApiException(
                __('Business details cannot be changed while the merchant is :status.', ['status' => __('statuses.merchant.'.$merchant->status->value)]),
                'merchant_not_editable',
                409,
            );
        }

        $merchant->fill($request->validated());
        $changes = $merchant->getDirty();

        if ($changes !== []) {
            $before = array_intersect_key($merchant->getOriginal(), $changes);
            $merchant->save();
            $audit->log('merchant.updated', $merchant, $before, $changes);
        }

        return $this->show($request);
    }

    /** The merchant owned by the signed-in user (404 if, oddly, there is none). */
    public static function current(Request $request): Merchant
    {
        /** @var User $user */
        $user = $request->user();

        return $user->merchant ?? throw new ApiException(__('No merchant profile for this account.'), 'not_found', 404);
    }
}
