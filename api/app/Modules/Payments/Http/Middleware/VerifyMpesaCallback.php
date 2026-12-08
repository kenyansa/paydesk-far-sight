<?php

namespace App\Modules\Payments\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the unauthenticated Daraja callback route (CLAUDE.md):
 *   - the {secret} URL segment must equal MPESA_CALLBACK_SECRET (constant-time);
 *   - if MPESA_ALLOWED_IPS is set, the caller's IP must be in it (IPs or CIDRs).
 * Anything else gets a bare 404 and nothing is stored, so the route does not
 * reveal that it exists.
 */
class VerifyMpesaCallback
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('services.mpesa.callback_secret');
        $given = (string) $request->route('secret');

        $secretOk = $expected !== '' && hash_equals($expected, $given);
        $allowed = config('services.mpesa.allowed_ips', []);
        $ipOk = $allowed === [] || IpUtils::checkIp((string) $request->ip(), $allowed);

        abort_unless($secretOk && $ipOk, 404);

        return $next($request);
    }
}
