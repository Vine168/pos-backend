<?php

declare(strict_types=1);

namespace App\Http\Middleware\Panels;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sign-in / sign-up pages: Khmer unless the visitor picked English (session `pos.locale`).
 * Signed-in users get their own language later (SetOfficeTenant).
 */
final class SetGuestLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->session()->get('pos.locale');
        app()->setLocale(in_array($locale, ['km', 'en'], true) ? $locale : 'km');

        return $next($request);
    }
}
