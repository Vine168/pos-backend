<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ApiExceptionRenderer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the response language for API and webhook requests from the
 * Accept-Language header (km or en). Anything unsupported falls back to
 * app.locale. Panel (Filament) requests are left alone.
 */
final class SetLocaleFromRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! ApiExceptionRenderer::shouldRenderForPath($request)) {
            return $next($request);
        }

        /** @var list<string> $supported */
        $supported = config('app.supported_locales', ['en']);

        $locale = $request->getPreferredLanguage($supported);

        if (is_string($locale) && in_array($locale, $supported, true)) {
            app()->setLocale($locale);
        }

        $response = $next($request);
        $response->headers->set('Content-Language', app()->getLocale());

        return $response;
    }
}
