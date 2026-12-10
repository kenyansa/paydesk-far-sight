<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\DemoAccounts;
use Illuminate\Http\JsonResponse;

/**
 * GET /demo: what the login page needs to offer the shared demo accounts.
 *
 * Demo mode off → { enabled: false }. On → also the accounts and their
 * shared password, which is public on purpose in a demo deployment. Either
 * way, payer_app_url says where the browser payer app is (null if nowhere).
 */
class DemoController extends Controller
{
    public function __invoke(DemoAccounts $demo): JsonResponse
    {
        $payerAppUrl = config('paydesk.payer_app_url');

        if (! $demo->enabled()) {
            return response()->json(['enabled' => false, 'payer_app_url' => $payerAppUrl]);
        }

        return response()->json([
            'enabled' => true,
            'payer_app_url' => $payerAppUrl,
            'password' => $demo->password(),
            'accounts' => $demo->listing(),
        ]);
    }
}
