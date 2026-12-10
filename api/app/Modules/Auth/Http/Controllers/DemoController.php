<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\DemoAccounts;
use Illuminate\Http\JsonResponse;

/**
 * GET /demo: what the login page needs to offer the shared demo accounts.
 *
 * Demo mode off → { enabled: false } and nothing else. On → the accounts and
 * their shared password, which is public on purpose in a demo deployment.
 */
class DemoController extends Controller
{
    public function __invoke(DemoAccounts $demo): JsonResponse
    {
        if (! $demo->enabled()) {
            return response()->json(['enabled' => false]);
        }

        return response()->json([
            'enabled' => true,
            'password' => $demo->password(),
            'accounts' => $demo->listing(),
        ]);
    }
}
