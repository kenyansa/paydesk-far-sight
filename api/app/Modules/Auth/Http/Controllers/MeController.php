<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Enums\Locale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The signed-in user's own profile. Any role. */
class MeController extends Controller
{
    /** GET /me → { user, merchant } (merchant is null for admins and payers). */
    public function show(Request $request): JsonResponse
    {
        return response()->json(AuthController::profile($request->user()));
    }

    /** PATCH /me/locale { locale: en|sw } → { user, merchant } */
    public function updateLocale(Request $request): JsonResponse
    {
        $data = $request->validate(['locale' => ['required', Rule::enum(Locale::class)]]);

        $user = $request->user();
        $user->update(['locale' => $data['locale']]);

        return response()->json(AuthController::profile($user));
    }
}
