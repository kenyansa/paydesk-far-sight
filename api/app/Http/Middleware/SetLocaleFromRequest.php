<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers in the client's language: API error and validation messages follow
 * the Accept-Language header (the web portal and mobile app send the UI
 * language). Supported: en (default) and sw. Emails do not use this; they
 * follow the recipient's saved `users.locale`.
 */
class SetLocaleFromRequest
{
    public const SUPPORTED = ['en', 'sw'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->getPreferredLanguage(self::SUPPORTED) ?? config('app.locale');
        app()->setLocale($locale);

        $response = $next($request);
        $response->headers->set('Content-Language', $locale);
        $response->setVary('Accept-Language', false);

        return $response;
    }
}
