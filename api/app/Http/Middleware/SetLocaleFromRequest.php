<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API messages follow the request's Accept-Language among the active locales (en, es),
 * falling back to en (P1-01). A signed-in user's own locale is applied by the auth layer.
 */
final class SetLocaleFromRequest
{
    /** Locales with complete translations today (pt and fr arrive later). */
    public const ACTIVE = ['en', 'es'];

    public function handle(Request $request, Closure $next): Response
    {
        $preferred = $request->getPreferredLanguage(self::ACTIVE);
        app()->setLocale(in_array($preferred, self::ACTIVE, true) ? $preferred : 'en');

        $response = $next($request);
        assert($response instanceof Response);

        return $response;
    }
}
