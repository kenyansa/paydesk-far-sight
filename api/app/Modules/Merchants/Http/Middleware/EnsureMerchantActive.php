<?php

namespace App\Modules\Merchants\Http\Middleware;

use App\Models\User;
use App\Support\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `merchant.active`: payment endpoints stay locked until KYC is approved.
 * Answers 403 { code: merchant_not_active } otherwise (spec §5).
 * Put it after auth:sanctum and role:merchant.
 */
class EnsureMerchantActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $merchant = $user instanceof User ? $user->merchant : null;

        if ($merchant === null || ! $merchant->isActive()) {
            throw new ApiException(
                __('Your merchant account is not active yet. Payments unlock once KYC is approved.'),
                'merchant_not_active',
                403,
            );
        }

        return $next($request);
    }
}
