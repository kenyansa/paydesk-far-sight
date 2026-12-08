<?php

namespace App\Modules\Auth\Http\Middleware;

use App\Models\User;
use App\Support\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Role gate for routes: `->middleware('role:admin')` or `role:merchant,admin`.
 *
 * Both checks must pass: the user's role, and the matching ability on the
 * Sanctum token (tokens are issued with their owner's role as the only
 * ability). Put it after auth:sanctum.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new ApiException(__('Unauthenticated.'), 'unauthenticated', 401);
        }

        $role = $user->role->value;

        if (! in_array($role, $roles, true) || ! $user->tokenCan($role)) {
            throw new ApiException(__('Your account cannot access this resource.'), 'forbidden_role', 403);
        }

        return $next($request);
    }
}
